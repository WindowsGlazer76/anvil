<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Tests\ResetsDatabase;
use App\Tests\UsesPhotos;
use Doctrine\DBAL\Connection;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpFoundation\File\UploadedFile;

final class PublicAreaTest extends WebTestCase
{
    use ResetsDatabase;
    use UsesPhotos;

    private KernelBrowser $client;
    private Connection $connection;

    protected function setUp(): void
    {
        $this->client = self::createClient();
        $this->connection = self::getContainer()->get(Connection::class);
        self::resetDatabase($this->connection);
        self::resetUploads();
    }

    public function testRootRedirectsToFix(): void
    {
        $this->client->request('GET', '/');

        self::assertResponseRedirects('/fix');
    }

    #[DataProvider('publicPages')]
    public function testPublicPagesAreReachable(string $url, string $headline): void
    {
        $this->client->request('GET', $url);

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('h1', $headline);
        self::assertSelectorExists('.titlebar .brand__name');
        self::assertSelectorTextContains('.demo-banner', 'Demo-Projekt');
        self::assertNoUntranslatedKeys((string) $this->client->getResponse()->getContent());
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function publicPages(): iterable
    {
        yield 'fix' => ['/fix', 'Was dürfen wir für Sie tun?'];
        yield 'repair' => ['/fix/reparatur', 'Reparatur beantragen'];
        yield 'maintenance' => ['/fix/wartung', 'Wartung beantragen'];
        yield 'contact' => ['/kontakt', 'Schreiben Sie uns'];
        yield 'imprint' => ['/impressum', 'Impressum'];
        yield 'privacy' => ['/datenschutz', 'Datenschutzerklärung'];
        yield 'terms' => ['/agb', 'Allgemeine Geschäftsbedingungen'];
    }

    public function testRepairRequestIsStoredAndConfirmed(): void
    {
        $this->client->request('GET', '/fix/reparatur');
        $this->client->submitForm('Antrag absenden', $this->requestFields());

        self::assertResponseRedirects('/bestaetigung');
        $this->client->followRedirect();
        self::assertSelectorTextContains('.details--numbers', 'AN-R-');
        self::assertSelectorTextContains('.details--numbers', 'KF-');

        self::assertSame(1, self::fetchInt($this->connection, "SELECT COUNT(*) FROM service_request WHERE type = 'REPAIR' AND status = 'OPEN'"));
        self::assertSame('WEB', $this->connection->fetchOne('SELECT source FROM contact_form'));
    }

    public function testConfirmationPageWithoutSubmissionRedirects(): void
    {
        $this->client->request('GET', '/bestaetigung');

        self::assertResponseRedirects('/fix');
    }

    public function testPhotosAreStoredUnderTheRequestNumberAndTime(): void
    {
        $this->submitRequestWithPhotos([self::photo('IMG_0001.png'), self::photo('defekt.PNG')]);

        self::assertResponseRedirects('/bestaetigung');

        $number = self::fetchString($this->connection, 'SELECT number FROM service_request');
        $createdAt = new \DateTimeImmutable(self::fetchString($this->connection, 'SELECT created_at FROM service_request'));
        $stamp = $createdAt->setTimezone(new \DateTimeZone('Europe/Berlin'))->format('Y.m.d-H.i.s');

        // Changes §8 A: <request number>_<YYYY.MM.DD-hh.mm.ss>_<position>.<extension>
        $expected = [$number.'_'.$stamp.'_1.png', $number.'_'.$stamp.'_2.png'];
        self::assertSame($expected, $this->connection->fetchFirstColumn('SELECT filename FROM request_image ORDER BY position'));
        self::assertSame($expected, self::uploadedFiles());
        self::assertSame(['image/png'], $this->connection->fetchFirstColumn('SELECT DISTINCT mime_type FROM request_image'));
        self::assertSame(0o600, fileperms(self::uploadDir().'/'.$expected[0]) & 0o777);
        // Stored unchanged (Changes §8 A).
        self::assertSame(base64_decode(self::PNG_PIXEL, true), file_get_contents(self::uploadDir().'/'.$expected[0]));
    }

    public function testRequestWithoutPhotosIsStillAccepted(): void
    {
        $this->submitRequestWithPhotos([]);

        self::assertResponseRedirects('/bestaetigung');
        self::assertSame(0, self::fetchInt($this->connection, 'SELECT COUNT(*) FROM request_image'));
    }

    public function testMoreThanThreePhotosAreRejected(): void
    {
        $this->submitRequestWithPhotos([self::photo(), self::photo(), self::photo(), self::photo()]);

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('.field--invalid', 'höchstens 3 Fotos');
        self::assertSame(0, self::fetchInt($this->connection, 'SELECT COUNT(*) FROM service_request'));
        self::assertSame([], self::uploadedFiles());
    }

    public function testFilesThatAreNotPhotosAreRejected(): void
    {
        // The name says JPEG, the content does not: the type comes from the content.
        $this->submitRequestWithPhotos([self::photo('urlaub.jpg', "<?php echo 'not a photo';")]);

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('.field--invalid', 'JPEG, PNG oder WebP');
        self::assertSame(0, self::fetchInt($this->connection, 'SELECT COUNT(*) FROM service_request'));
        self::assertSame([], self::uploadedFiles());
    }

    public function testInvalidRequestShowsErrorsAndStoresNothing(): void
    {
        $this->client->request('GET', '/fix/wartung');
        $this->client->submitForm('Antrag absenden', [
            'service_request[device]' => '',
            'service_request[contactForm][email]' => 'keine-mail',
        ]);

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorExists('.field--invalid');
        self::assertSame(0, self::fetchInt($this->connection, 'SELECT COUNT(*) FROM service_request'));
    }

    public function testFilledHoneypotIsRejected(): void
    {
        $fields = $this->requestFields();
        $fields['service_request[website]'] = 'https://spam.example';

        $this->client->request('GET', '/fix/reparatur');
        $this->client->submitForm('Antrag absenden', $fields);

        self::assertResponseStatusCodeSame(422);
        self::assertSame(0, self::fetchInt($this->connection, 'SELECT COUNT(*) FROM service_request'));
    }

    public function testContactPageRequiresAMessage(): void
    {
        $fields = [];
        foreach ($this->contactFields() as $name => $value) {
            $fields['contact_page['.$name.']'] = $value;
        }

        $this->client->request('GET', '/kontakt');
        $this->client->submitForm('Nachricht senden', $fields);
        self::assertResponseStatusCodeSame(422);

        $fields['contact_page[message]'] = 'Haben Sie samstags geöffnet?';
        $this->client->submitForm('Nachricht senden', $fields);
        self::assertResponseRedirects('/bestaetigung');

        self::assertSame(1, self::fetchInt($this->connection, 'SELECT COUNT(*) FROM contact_form'));
        self::assertSame(0, self::fetchInt($this->connection, 'SELECT COUNT(*) FROM service_request'));
    }

    /**
     * Submits the repair form with the given photos. BrowserKit cannot fill a
     * multiple file field, so the files are sent next to the form values.
     *
     * @param list<UploadedFile> $photos
     */
    private function submitRequestWithPhotos(array $photos): void
    {
        $crawler = $this->client->request('GET', '/fix/reparatur');
        $form = $crawler->selectButton('Antrag absenden')->form($this->requestFields());

        $this->client->request('POST', '/fix/reparatur', $form->getPhpValues(), ['service_request' => ['images' => $photos]]);
    }

    /**
     * @return array<string, string>
     */
    private function requestFields(): array
    {
        $fields = [
            'service_request[device]' => 'Laptop',
            'service_request[description]' => 'Display bleibt schwarz.',
        ];
        foreach ($this->contactFields() as $name => $value) {
            $fields['service_request[contactForm]['.$name.']'] = $value;
        }

        return $fields;
    }

    /**
     * @return array<string, string>
     */
    private function contactFields(): array
    {
        return [
            'firstName' => 'Max',
            'lastName' => 'Mustermann',
            'street' => 'Musterweg 2',
            'postalCode' => '54321',
            'city' => 'Beispielstadt',
            'country' => 'Deutschland',
            'mobilePhone' => '+49 170 1234567',
            'email' => 'max@example.com',
        ];
    }
}

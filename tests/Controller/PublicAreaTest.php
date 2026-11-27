<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Tests\ResetsDatabase;
use Doctrine\DBAL\Connection;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class PublicAreaTest extends WebTestCase
{
    use ResetsDatabase;

    private KernelBrowser $client;
    private Connection $connection;

    protected function setUp(): void
    {
        $this->client = self::createClient();
        $this->connection = self::getContainer()->get(Connection::class);
        self::resetDatabase($this->connection);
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

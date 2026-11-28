<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Entity\ContactForm;
use App\Entity\ServiceRequest;
use App\Enum\ContactSource;
use App\Enum\RequestType;
use App\Form\Data\OrderCreationData;
use App\Tests\ResetsDatabase;
use App\Tests\UsesPhotos;
use App\Workflow\ServiceWorkflow;
use Doctrine\DBAL\Connection;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Security\Core\User\UserInterface;
use Symfony\Component\Security\Core\User\UserProviderInterface;

final class AdminAreaTest extends WebTestCase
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

    #[DataProvider('adminPages')]
    public function testAdminPagesRequireLogin(string $url): void
    {
        $this->client->request('GET', $url);

        self::assertResponseRedirects('/admin/login');
    }

    #[DataProvider('adminPages')]
    public function testAdminPagesWorkWhenLoggedIn(string $url): void
    {
        $this->logIn();
        $this->client->request('GET', $url);

        self::assertResponseIsSuccessful();
        self::assertSelectorExists('.menubar__logout');
        self::assertNoUntranslatedKeys((string) $this->client->getResponse()->getContent());
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function adminPages(): iterable
    {
        yield 'home' => ['/admin'];
        yield 'requests' => ['/admin/antraege'];
        yield 'requests open' => ['/admin/antraege?status=offen'];
        yield 'new repair' => ['/admin/antraege/neu/reparatur'];
        yield 'orders' => ['/admin/auftraege?status=storno'];
        yield 'completions' => ['/admin/abschluesse'];
        yield 'customers' => ['/admin/kundendaten?filter=ohne-kontext'];
    }

    public function testLoginPageIsPublic(): void
    {
        $this->client->request('GET', '/admin/login');

        self::assertResponseIsSuccessful();
        self::assertSelectorExists('input[name="_password"]');
    }

    public function testCompleteFlowThroughTheAdminArea(): void
    {
        $this->logIn();

        // "+" button: manual request, source MANUAL, no IP.
        $this->client->request('GET', '/admin/antraege/neu/wartung');
        $this->client->submitForm('Erstellen', [
            'service_request[device]' => 'Fernseher',
            'service_request[description]' => 'Jährliche Inspektion.',
            'service_request[contactForm][firstName]' => 'Ali',
            'service_request[contactForm][lastName]' => 'Beispiel',
            'service_request[contactForm][street]' => 'Hauptstraße 5',
            'service_request[contactForm][postalCode]' => '10115',
            'service_request[contactForm][city]' => 'Berlin',
            'service_request[contactForm][country]' => 'Deutschland',
            'service_request[contactForm][mobilePhone]' => '0170 7654321',
            'service_request[contactForm][email]' => 'ali@example.com',
        ]);
        self::assertResponseRedirects();
        $requestNumber = self::fetchString($this->connection, 'SELECT number FROM service_request');
        self::assertStringStartsWith('AN-W-', $requestNumber);
        self::assertSame(['MANUAL', null], $this->connection->fetchNumeric('SELECT source, ip_address FROM contact_form'));

        // Create the order.
        $this->client->request('GET', '/admin/antraege/'.$requestNumber.'/auftrag');
        $this->client->submitForm('Bestätigen', [
            'order_creation[estimatedPrice]' => '79.5',
            'order_creation[inboundTrackingNumber]' => 'TRACK-IN-1',
            'order_creation[inboundLabelInvoiceNumber]' => 'INV-IN-1',
        ]);
        self::assertResponseRedirects();
        $orderNumber = self::fetchString($this->connection, 'SELECT number FROM service_order');
        self::assertStringStartsWith('AU-W-', $orderNumber);
        self::assertSame('79.50', $this->connection->fetchOne('SELECT estimated_price FROM service_order'));

        // Complete it with the final price.
        $this->client->request('GET', '/admin/auftraege/'.$orderNumber.'/abschluss');
        $this->client->submitForm('Bestätigen', [
            'order_completion[finalPrice]' => '84.00',
            'order_completion[returnTrackingNumber]' => 'TRACK-OUT-1',
            'order_completion[returnLabelInvoiceNumber]' => 'INV-OUT-1',
        ]);
        self::assertResponseRedirects();
        $completionNumber = self::fetchString($this->connection, 'SELECT number FROM order_completion');
        self::assertStringStartsWith('AA-', $completionNumber);
        self::assertSame('COMPLETED', $this->connection->fetchOne('SELECT status FROM service_order'));

        // Cancel the completion via the POST form on the detail page.
        $this->client->request('GET', '/admin/abschluesse/'.$completionNumber);
        $this->client->submitForm('Stornieren');
        self::assertResponseRedirects('/admin/abschluesse/'.$completionNumber);
        self::assertSame('CANCELLED', $this->connection->fetchOne('SELECT status FROM order_completion'));
        self::assertSame('OPEN', $this->connection->fetchOne('SELECT status FROM service_order'));

        // Detail pages and the dashboard render with data.
        $contactNumber = self::fetchString($this->connection, 'SELECT number FROM contact_form');
        foreach ([
            '/admin',
            '/admin/antraege',
            '/admin/antraege/'.$requestNumber,
            '/admin/auftraege',
            '/admin/auftraege/'.$orderNumber,
            '/admin/auftraege/'.$orderNumber.'/abschluss',
            '/admin/abschluesse',
            '/admin/abschluesse/'.$completionNumber,
            '/admin/kundendaten',
            '/admin/kundendaten/'.$contactNumber,
        ] as $url) {
            $this->client->request('GET', $url);
            self::assertResponseIsSuccessful($url);
            self::assertNoUntranslatedKeys((string) $this->client->getResponse()->getContent());
        }
    }

    public function testCancelWithoutValidCsrfTokenIsRejected(): void
    {
        $this->logIn();
        $this->connection->executeStatement("INSERT INTO contact_form (number, first_name, last_name, street, postal_code, city, country, mobile_phone, email, source, created_at) VALUES ('KF-1', 'A', 'B', 'C', '1', 'D', 'E', '0170', 'a@example.com', 'WEB', now())");
        $this->connection->executeStatement("INSERT INTO service_request (number, type, device, description, status, created_at, contact_form_id) VALUES ('AN-R-1', 'REPAIR', 'X', 'Y', 'OPEN', now(), 1)");

        $this->client->request('POST', '/admin/antraege/AN-R-1/storno', ['_token' => 'invalid']);

        self::assertResponseStatusCodeSame(403);
        self::assertSame('OPEN', $this->connection->fetchOne('SELECT status FROM service_request'));
    }

    /**
     * Uses the real user from the configured provider. A hand-made user object would
     * differ from the refreshed one and Symfony would log it out on the next request.
     */
    public function testPhotosAreShownOnRequestAndOrderAndServedOnlyToAdmins(): void
    {
        $workflow = self::getContainer()->get(ServiceWorkflow::class);
        $request = $this->newRequest();
        $workflow->submitRequest($request, ContactSource::Web, null, [self::photo()]);
        $filename = self::fetchString($this->connection, 'SELECT filename FROM request_image');

        // The order reaches the photos through its request (Changes §8 A). Created
        // before the first HTTP request, which reboots the kernel.
        $data = new OrderCreationData();
        $data->estimatedPrice = '49.00';
        $data->inboundTrackingNumber = '00340434161234567890';
        $data->inboundLabelInvoiceNumber = 'LBL-1';
        $order = $workflow->createOrder($request, $data);

        $url = '/admin/fotos/'.$filename;

        // Not logged in: no photo.
        $this->client->request('GET', $url);
        self::assertResponseRedirects('/admin/login');

        $this->logIn();
        $this->client->request('GET', $url);
        self::assertResponseIsSuccessful();
        self::assertResponseHeaderSame('Content-Type', 'image/png');
        self::assertResponseHeaderSame('X-Content-Type-Options', 'nosniff');
        self::assertStringContainsString('sandbox', (string) $this->client->getResponse()->headers->get('Content-Security-Policy'));
        self::assertStringContainsString('no-store', (string) $this->client->getResponse()->headers->get('Cache-Control'));

        // Unknown names are not served, even if a file with that name existed.
        $this->client->request('GET', '/admin/fotos/AN-R-000000000000_2026.01.01-00.00.00_1.png');
        self::assertResponseStatusCodeSame(404);

        $this->client->request('GET', '/admin/antraege/'.$request->getNumber());
        self::assertSelectorExists('.gallery img[src="'.$url.'"]');

        $this->client->request('GET', '/admin/auftraege/'.$order->getNumber());
        self::assertResponseIsSuccessful();
        self::assertSelectorExists('.gallery img[src="'.$url.'"]');
        self::assertSelectorTextContains('.gallery__caption', $filename);
    }

    public function testRequestWithoutPhotosSaysSo(): void
    {
        $request = $this->newRequest();
        self::getContainer()->get(ServiceWorkflow::class)->submitRequest($request, ContactSource::Manual, null);

        $this->logIn();
        $this->client->request('GET', '/admin/antraege/'.$request->getNumber());

        self::assertSelectorTextContains('main', 'Keine Fotos angehängt.');
    }

    private function newRequest(): ServiceRequest
    {
        $contactForm = new ContactForm();
        $contactForm->setFirstName('Erika');
        $contactForm->setLastName('Mustermann');
        $contactForm->setStreet('Musterstraße 1');
        $contactForm->setPostalCode('12345');
        $contactForm->setCity('Musterstadt');
        $contactForm->setCountry('Deutschland');
        $contactForm->setMobilePhone('0170 0000000');
        $contactForm->setEmail('erika@example.com');

        $request = new ServiceRequest(RequestType::Repair, $contactForm);
        $request->setDevice('Kaffeevollautomat');
        $request->setDescription('Mahlwerk blockiert.');

        return $request;
    }

    private function logIn(): void
    {
        /** @var UserProviderInterface<UserInterface> $provider */
        $provider = self::getContainer()->get('security.user.provider.concrete.admin_in_memory');
        $this->client->loginUser($provider->loadUserByIdentifier('Ausbildung_FIAE_2026'));
    }
}

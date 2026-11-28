<?php

declare(strict_types=1);

namespace App\Tests\Pdf;

use App\Entity\ContactForm;
use App\Entity\ServiceRequest;
use App\Enum\ContactSource;
use App\Enum\RequestType;
use App\Form\Data\OrderCompletionData;
use App\Form\Data\OrderCreationData;
use App\Pdf\DocumentRenderer;
use App\Tests\ResetsDatabase;
use App\Workflow\ServiceWorkflow;
use Doctrine\DBAL\Connection;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Security\Core\User\UserInterface;
use Symfony\Component\Security\Core\User\UserProviderInterface;

/**
 * Order and completion documents (Changes §8 B and C).
 */
final class DocumentPdfTest extends WebTestCase
{
    use ResetsDatabase;

    private KernelBrowser $client;

    protected function setUp(): void
    {
        $this->client = self::createClient();
        $this->client->disableReboot();
        self::resetDatabase(self::getContainer()->get(Connection::class));
        FakeGotenberg::reset();
    }

    public function testOrderDocumentContainsWhatTheCustomerNeeds(): void
    {
        [$order] = $this->createOrderAndCompletion();

        $html = self::getContainer()->get(DocumentRenderer::class)->orderHtml($order);

        self::assertStringContainsString('Reparaturauftrag', $html);
        self::assertStringContainsString($order->getNumber(), $html);
        self::assertStringContainsString($order->getServiceRequest()->getNumber(), $html);
        self::assertStringContainsString('Erika Mustermann', $html);
        self::assertStringContainsString('Kaffeevollautomat', $html);
        self::assertStringContainsString('49,90 €', $html);
        self::assertStringContainsString('TRACK-IN-1', $html);
        // Consent refers to the exact terms version of the order (ADR-009).
        self::assertStringContainsString('in der Fassung vom 26.11.2026', $html);
        self::assertStringContainsString('/agb/2026-11-26', $html);
        self::assertStringContainsString('Unterschrift', $html);
        // Internal data stays out of the customer document.
        self::assertStringNotContainsString('INV-IN-1', $html);
        self::assertStringNotContainsString('203.0.113.7', $html);
        self::assertStringNotContainsString('STORNIERT', $html);
        self::assertNoUntranslatedKeys($html);
    }

    public function testCompletionDocumentShowsBothPricesAndIsNoInvoice(): void
    {
        [, $completion] = $this->createOrderAndCompletion();

        $html = self::getContainer()->get(DocumentRenderer::class)->completionHtml($completion);

        self::assertStringContainsString($completion->getNumber(), $html);
        self::assertStringContainsString('keine Rechnung', $html);
        self::assertStringContainsString('49,90 €', $html);
        self::assertStringContainsString('54,90 €', $html);
        self::assertStringContainsString('TRACK-OUT-1', $html);
        self::assertStringNotContainsString('INV-OUT-1', $html);
        self::assertNoUntranslatedKeys($html);
    }

    public function testCancelledDocumentIsMarked(): void
    {
        [$order, $completion] = $this->createOrderAndCompletion();
        $workflow = self::getContainer()->get(ServiceWorkflow::class);
        $workflow->cancelCompletion($completion);
        $workflow->cancelOrder($order);

        $renderer = self::getContainer()->get(DocumentRenderer::class);

        self::assertStringContainsString('STORNIERT', $renderer->orderHtml($order));
        self::assertStringContainsString('STORNIERT', $renderer->completionHtml($completion));
    }

    public function testOrderPdfDownload(): void
    {
        [$order] = $this->createOrderAndCompletion();
        $this->logIn();

        $this->client->request('GET', '/admin/auftraege/'.$order->getNumber().'/pdf');

        self::assertResponseIsSuccessful();
        self::assertResponseHeaderSame('Content-Type', 'application/pdf');
        self::assertStringContainsString('attachment; filename=Auftrag_'.$order->getNumber().'.pdf', (string) $this->client->getResponse()->headers->get('Content-Disposition'));
        self::assertStringContainsString('no-store', (string) $this->client->getResponse()->headers->get('Cache-Control'));
        self::assertStringStartsWith('%PDF-', (string) $this->client->getResponse()->getContent());

        // What was sent to Gotenberg: the Chromium route, the document and the footer.
        self::assertStringEndsWith('/forms/chromium/convert/html', (string) FakeGotenberg::$lastUrl);
        self::assertStringContainsString('filename="index.html"', FakeGotenberg::$lastBody);
        self::assertStringContainsString('filename="footer.html"', FakeGotenberg::$lastBody);
        self::assertStringContainsString($order->getNumber(), FakeGotenberg::$lastBody);
    }

    public function testCompletionPdfDownload(): void
    {
        [, $completion] = $this->createOrderAndCompletion();
        $this->logIn();

        $this->client->request('GET', '/admin/abschluesse/'.$completion->getNumber().'/pdf');

        self::assertResponseIsSuccessful();
        self::assertStringContainsString('Auftragsabschluss_'.$completion->getNumber().'.pdf', (string) $this->client->getResponse()->headers->get('Content-Disposition'));
    }

    public function testPdfFailureShowsAMessageInsteadOfAnError(): void
    {
        [$order] = $this->createOrderAndCompletion();
        $this->logIn();
        FakeGotenberg::$fail = true;

        $this->client->request('GET', '/admin/auftraege/'.$order->getNumber().'/pdf');

        self::assertResponseRedirects('/admin/auftraege/'.$order->getNumber());
        $this->client->followRedirect();
        self::assertSelectorTextContains('.alert--error', 'PDF konnte gerade nicht erzeugt werden');
    }

    public function testPdfRequiresLogin(): void
    {
        [$order] = $this->createOrderAndCompletion();

        $this->client->request('GET', '/admin/auftraege/'.$order->getNumber().'/pdf');

        self::assertResponseRedirects('/admin/login');
        self::assertNull(FakeGotenberg::$lastUrl);
    }

    public function testTermsVersionPageIsReachable(): void
    {
        $this->client->request('GET', '/agb/2026-11-26');
        self::assertResponseIsSuccessful();

        $this->client->request('GET', '/agb/1999-01-01');
        self::assertResponseStatusCodeSame(404);
    }

    /**
     * @return array{\App\Entity\ServiceOrder, \App\Entity\OrderCompletion}
     */
    private function createOrderAndCompletion(): array
    {
        $workflow = self::getContainer()->get(ServiceWorkflow::class);

        $contactForm = new ContactForm();
        $contactForm->setFirstName('Erika');
        $contactForm->setLastName('Mustermann');
        $contactForm->setStreet('Musterstraße 1');
        $contactForm->setPostalCode('12345');
        $contactForm->setCity('Musterstadt');
        $contactForm->setCountry('Deutschland');
        $contactForm->setMobilePhone('+49 151 00000000');
        $contactForm->setEmail('erika@example.com');

        $request = new ServiceRequest(RequestType::Repair, $contactForm);
        $request->setDevice('Kaffeevollautomat');
        $request->setDescription('Mahlwerk blockiert.');
        $workflow->submitRequest($request, ContactSource::Web, '203.0.113.7');

        $orderData = new OrderCreationData();
        $orderData->estimatedPrice = '49.90';
        $orderData->inboundTrackingNumber = 'TRACK-IN-1';
        $orderData->inboundLabelInvoiceNumber = 'INV-IN-1';
        $order = $workflow->createOrder($request, $orderData);

        $completionData = new OrderCompletionData();
        $completionData->finalPrice = '54.90';
        $completionData->returnTrackingNumber = 'TRACK-OUT-1';
        $completionData->returnLabelInvoiceNumber = 'INV-OUT-1';
        $completion = $workflow->completeOrder($order, $completionData);

        return [$order, $completion];
    }

    private function logIn(): void
    {
        /** @var UserProviderInterface<UserInterface> $provider */
        $provider = self::getContainer()->get('security.user.provider.concrete.admin_in_memory');
        $this->client->loginUser($provider->loadUserByIdentifier('Ausbildung_FIAE_2026'));
    }
}

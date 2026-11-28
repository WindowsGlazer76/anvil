<?php

declare(strict_types=1);

namespace App\Tests\Workflow;

use App\Entity\ContactForm;
use App\Entity\ServiceRequest;
use App\Enum\CompletionStatus;
use App\Enum\ContactSource;
use App\Enum\OrderStatus;
use App\Enum\RequestStatus;
use App\Enum\RequestType;
use App\Form\Data\OrderCompletionData;
use App\Form\Data\OrderCreationData;
use App\Tests\ResetsDatabase;
use App\Tests\UsesPhotos;
use App\Workflow\InvalidTransitionException;
use App\Workflow\ServiceWorkflow;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\HttpFoundation\File\UploadedFile;

/**
 * Status transitions from Changes §9.
 */
final class ServiceWorkflowTest extends KernelTestCase
{
    use ResetsDatabase;
    use UsesPhotos;

    private ServiceWorkflow $workflow;
    private EntityManagerInterface $entityManager;

    protected function setUp(): void
    {
        self::bootKernel();
        $this->workflow = self::getContainer()->get(ServiceWorkflow::class);
        $this->entityManager = self::getContainer()->get(EntityManagerInterface::class);
        self::resetDatabase($this->entityManager->getConnection());
    }

    public function testSubmittedRequestGetsNumbersAndIsOpen(): void
    {
        $request = $this->submitRequest(RequestType::Maintenance);

        self::assertMatchesRegularExpression('/^AN-W-\d{8}0001$/', $request->getNumber());
        self::assertMatchesRegularExpression('/^KF-\d{8}0001$/', $request->getContactForm()->getNumber());
        self::assertSame(RequestStatus::Open, $request->getStatus());
        self::assertSame('203.0.113.7', $request->getContactForm()->getIpAddress());
        self::assertSame(ContactSource::Web, $request->getContactForm()->getSource());
    }

    public function testManualRequestStoresNoIpAddress(): void
    {
        $request = $this->submitRequest(RequestType::Repair, ContactSource::Manual);

        self::assertNull($request->getContactForm()->getIpAddress());
        self::assertSame(ContactSource::Manual, $request->getContactForm()->getSource());
    }

    public function testFullLifecycleWithCancellations(): void
    {
        $request = $this->submitRequest(RequestType::Repair);

        $order = $this->workflow->createOrder($request, $this->orderData());
        self::assertMatchesRegularExpression('/^AU-R-\d{12}$/', $order->getNumber());
        self::assertSame(RequestStatus::Converted, $request->getStatus());
        self::assertSame(OrderStatus::Open, $order->getStatus());
        self::assertSame('2026-11-26', $order->getTermsVersion());
        self::assertSame('49.90', $order->getEstimatedPrice());

        $completion = $this->workflow->completeOrder($order, $this->completionData());
        self::assertMatchesRegularExpression('/^AA-\d{12}$/', $completion->getNumber());
        self::assertSame(OrderStatus::Completed, $order->getStatus());

        // Cancelling the completion re-opens the order.
        $this->workflow->cancelCompletion($completion);
        self::assertSame(CompletionStatus::Cancelled, $completion->getStatus());
        self::assertSame(OrderStatus::Open, $order->getStatus());

        // Cancelling the order re-opens the request.
        $this->workflow->cancelOrder($order);
        self::assertSame(OrderStatus::Cancelled, $order->getStatus());
        self::assertSame(RequestStatus::Open, $request->getStatus());

        // A request may get a new order after the previous one was cancelled.
        $secondOrder = $this->workflow->createOrder($request, $this->orderData());
        self::assertNotSame($order->getNumber(), $secondOrder->getNumber());
        self::assertCount(2, $request->getOrders());
    }

    public function testConvertedRequestCannotBeCancelledDirectly(): void
    {
        $request = $this->submitRequest(RequestType::Repair);
        $this->workflow->createOrder($request, $this->orderData());

        $this->expectException(InvalidTransitionException::class);
        $this->workflow->cancelRequest($request);
    }

    public function testCompletedOrderCannotBeCancelledDirectly(): void
    {
        $request = $this->submitRequest(RequestType::Repair);
        $order = $this->workflow->createOrder($request, $this->orderData());
        $this->workflow->completeOrder($order, $this->completionData());

        $this->expectException(InvalidTransitionException::class);
        $this->workflow->cancelOrder($order);
    }

    public function testCancelledRequestCannotBeReopenedOrConverted(): void
    {
        $request = $this->submitRequest(RequestType::Repair);
        $this->workflow->cancelRequest($request);
        self::assertSame(RequestStatus::Cancelled, $request->getStatus());

        $this->expectException(InvalidTransitionException::class);
        $this->workflow->createOrder($request, $this->orderData());
    }

    public function testRejectedTransitionKeepsTheEntityManagerUsable(): void
    {
        $request = $this->submitRequest(RequestType::Repair);
        $this->workflow->cancelRequest($request);

        try {
            $this->workflow->cancelRequest($request);
            self::fail('Expected an InvalidTransitionException.');
        } catch (InvalidTransitionException) {
        }

        self::assertTrue($this->entityManager->isOpen());
        $this->submitRequest(RequestType::Repair);
    }

    public function testDatabaseAllowsOnlyOneActiveOrderPerRequest(): void
    {
        $request = $this->submitRequest(RequestType::Repair);
        $order = $this->workflow->createOrder($request, $this->orderData());

        // Bypass the workflow to prove the partial unique index is the last line of defence.
        $this->expectException(UniqueConstraintViolationException::class);
        $this->entityManager->getConnection()->executeStatement(
            "INSERT INTO service_order (number, service_request_id, estimated_price, inbound_tracking_number, inbound_label_invoice_number, terms_version, status, created_at)
             VALUES ('AU-R-TEST', :request, 1, 'x', 'y', '2026-11-26', 'OPEN', now())",
            ['request' => $order->getServiceRequest()->getId()],
        );
    }

    public function testFailedSubmissionLeavesNoRecordsAndNoFiles(): void
    {
        self::resetUploads();

        // The first photo is stored, the second has an unsupported type (only possible
        // when the form is bypassed): everything is rolled back, files included.
        try {
            $this->submitRequest(RequestType::Repair, images: [self::photo(), self::photo('notiz.txt', 'kein Foto')]);
            self::fail('Expected the submission to fail.');
        } catch (\InvalidArgumentException) {
        }

        self::assertSame(0, self::fetchInt($this->entityManager->getConnection(), 'SELECT COUNT(*) FROM service_request'));
        self::assertSame(0, self::fetchInt($this->entityManager->getConnection(), 'SELECT COUNT(*) FROM request_image'));
        self::assertSame([], self::uploadedFiles());
    }

    /**
     * @param list<UploadedFile> $images
     */
    private function submitRequest(RequestType $type, ContactSource $source = ContactSource::Web, array $images = []): ServiceRequest
    {
        $contactForm = new ContactForm();
        $contactForm->setFirstName('Erika');
        $contactForm->setLastName('Mustermann');
        $contactForm->setStreet('Musterstraße 1');
        $contactForm->setPostalCode('12345');
        $contactForm->setCity('Musterstadt');
        $contactForm->setCountry('Deutschland');
        $contactForm->setMobilePhone('+49 151 00000000');
        $contactForm->setEmail('erika@example.com');

        $request = new ServiceRequest($type, $contactForm);
        $request->setDevice('Kaffeevollautomat');
        $request->setDescription('Mahlwerk blockiert.');

        $this->workflow->submitRequest($request, $source, '203.0.113.7', $images);

        return $request;
    }

    private function orderData(): OrderCreationData
    {
        $data = new OrderCreationData();
        $data->estimatedPrice = '49.90';
        $data->inboundTrackingNumber = '00340434161234567890';
        $data->inboundLabelInvoiceNumber = 'LBL-2026-001';

        return $data;
    }

    private function completionData(): OrderCompletionData
    {
        $data = new OrderCompletionData();
        $data->finalPrice = '54.90';
        $data->returnTrackingNumber = '00340434169876543210';
        $data->returnLabelInvoiceNumber = 'LBL-2026-002';

        return $data;
    }
}

<?php

declare(strict_types=1);

namespace App\Workflow;

use App\Entity\ContactForm;
use App\Entity\OrderCompletion;
use App\Entity\RequestImage;
use App\Entity\ServiceOrder;
use App\Entity\ServiceRequest;
use App\Enum\CompletionStatus;
use App\Enum\ContactSource;
use App\Enum\OrderStatus;
use App\Enum\RequestStatus;
use App\Form\Data\OrderCompletionData;
use App\Form\Data\OrderCreationData;
use App\Legal\TermsCatalog;
use App\Numbering\NumberGenerator;
use App\Upload\RequestImageStorage;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;
use Symfony\Component\HttpFoundation\File\UploadedFile;

/**
 * All state changes of requests, orders and completions (Changes §8, §9).
 *
 * Every action runs in one transaction together with its side effect. The records
 * involved are locked (SELECT … FOR UPDATE) and re-read first, so two people clicking
 * at the same time cannot both pass the status check. The partial unique indexes
 * stay as a last line of defence.
 */
final class ServiceWorkflow
{
    private const CONTACT_FORM_PREFIX = 'KF';
    private const COMPLETION_PREFIX = 'AA';

    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly NumberGenerator $numberGenerator,
        private readonly TermsCatalog $termsCatalog,
        private readonly ClockInterface $clock,
        private readonly RequestImageStorage $imageStorage,
    ) {
    }

    /**
     * Flow A: request plus embedded contact form, stored together (status OPEN),
     * with up to three photos (Changes §8 A).
     *
     * @param list<UploadedFile> $images already validated by the form
     */
    public function submitRequest(ServiceRequest $request, ContactSource $source, ?string $ipAddress, array $images = []): void
    {
        if (\count($images) > RequestImageStorage::MAX_IMAGES) {
            throw new \InvalidArgumentException(\sprintf('At most %d images per request.', RequestImageStorage::MAX_IMAGES));
        }

        // Files are moved inside the transaction, because their names need the request
        // number. If anything fails, the database rolls back and the files are removed,
        // so neither side is left with half a request.
        $storedFiles = [];

        try {
            $this->transactional(function () use ($request, $source, $ipAddress, $images, &$storedFiles): void {
                $now = $this->now();
                $contactForm = $request->getContactForm();

                $contactForm->register($this->numberGenerator->next(self::CONTACT_FORM_PREFIX, $now), $source, $ipAddress, $now);
                $request->register($this->numberGenerator->next($request->getType()->requestPrefix(), $now), $now);

                $this->entityManager->persist($contactForm);
                $this->entityManager->persist($request);

                foreach ($images as $index => $file) {
                    $position = $index + 1;
                    $filename = $this->imageStorage->filenameFor($request->getNumber(), $now, $position, (string) $file->getMimeType());
                    $stored = $this->imageStorage->store($file, $filename);
                    $storedFiles[] = $filename;

                    $image = new RequestImage($request, $position, $filename, $stored['mimeType'], $stored['size'], $now);
                    $request->addImage($image);
                    $this->entityManager->persist($image);
                }
            });
        } catch (\Throwable $exception) {
            foreach ($storedFiles as $filename) {
                $this->imageStorage->delete($filename);
            }

            throw $exception;
        }
    }

    /**
     * Standalone contact form from /kontakt.
     */
    public function submitContactForm(ContactForm $contactForm, ?string $ipAddress): void
    {
        $this->transactional(function () use ($contactForm, $ipAddress): void {
            $now = $this->now();
            $contactForm->register($this->numberGenerator->next(self::CONTACT_FORM_PREFIX, $now), ContactSource::Web, $ipAddress, $now);
            $this->entityManager->persist($contactForm);
        });
    }

    /**
     * Flow B: OPEN request → CONVERTED, new order OPEN.
     */
    public function createOrder(ServiceRequest $request, OrderCreationData $data): ServiceOrder
    {
        return $this->transactional(function () use ($request, $data): ServiceOrder {
            $this->lock($request);

            if (!$request->isOpen()) {
                throw new InvalidTransitionException('workflow.request_not_open');
            }

            $now = $this->now();
            $order = new ServiceOrder(
                $request,
                $this->numberGenerator->next($request->getType()->orderPrefix(), $now),
                (string) $data->estimatedPrice,
                (string) $data->inboundTrackingNumber,
                (string) $data->inboundLabelInvoiceNumber,
                $this->termsCatalog->currentVersion(),
                $now,
            );
            $request->setStatus(RequestStatus::Converted);
            $this->entityManager->persist($order);

            return $order;
        });
    }

    /**
     * OPEN request → CANCELLED. A converted request cannot be cancelled directly.
     */
    public function cancelRequest(ServiceRequest $request): void
    {
        $this->transactional(function () use ($request): void {
            $this->lock($request);

            if (!$request->isOpen()) {
                throw new InvalidTransitionException('workflow.request_not_open');
            }

            $request->setStatus(RequestStatus::Cancelled);
        });
    }

    /**
     * OPEN order → CANCELLED, its request goes back to OPEN.
     */
    public function cancelOrder(ServiceOrder $order): void
    {
        $this->transactional(function () use ($order): void {
            $request = $order->getServiceRequest();
            $this->lock($request);
            $this->lock($order);

            if (!$order->isOpen()) {
                throw new InvalidTransitionException('workflow.order_not_open');
            }

            $order->setStatus(OrderStatus::Cancelled);
            $request->setStatus(RequestStatus::Open);
        });
    }

    /**
     * Flow C: OPEN order → COMPLETED, new completion.
     */
    public function completeOrder(ServiceOrder $order, OrderCompletionData $data): OrderCompletion
    {
        return $this->transactional(function () use ($order, $data): OrderCompletion {
            $this->lock($order);

            if (!$order->isOpen()) {
                throw new InvalidTransitionException('workflow.order_not_open');
            }

            $now = $this->now();
            $completion = new OrderCompletion(
                $order,
                $this->numberGenerator->next(self::COMPLETION_PREFIX, $now),
                (string) $data->finalPrice,
                (string) $data->returnTrackingNumber,
                (string) $data->returnLabelInvoiceNumber,
                $now,
            );
            $order->setStatus(OrderStatus::Completed);
            $this->entityManager->persist($completion);

            return $completion;
        });
    }

    /**
     * COMPLETED completion → CANCELLED, its order goes back to OPEN.
     */
    public function cancelCompletion(OrderCompletion $completion): void
    {
        $this->transactional(function () use ($completion): void {
            $order = $completion->getServiceOrder();
            $this->lock($order);
            $this->lock($completion);

            if (!$completion->isActive()) {
                throw new InvalidTransitionException('workflow.completion_not_active');
            }

            $completion->setStatus(CompletionStatus::Cancelled);
            $order->setStatus(OrderStatus::Open);
        });
    }

    /**
     * Like EntityManager::wrapInTransaction(), but keeps the EntityManager open when
     * the callback throws. Callbacks check every precondition before they change
     * anything, so a rejected transition leaves no pending changes behind.
     *
     * @template T
     *
     * @param callable(): T $operation
     *
     * @return T
     */
    private function transactional(callable $operation): mixed
    {
        $connection = $this->entityManager->getConnection();
        $connection->beginTransaction();

        try {
            $result = $operation();
            $this->entityManager->flush();
            $connection->commit();

            return $result;
        } catch (\Throwable $exception) {
            $connection->rollBack();

            throw $exception;
        }
    }

    private function lock(object $entity): void
    {
        $this->entityManager->refresh($entity, LockMode::PESSIMISTIC_WRITE);
    }

    private function now(): \DateTimeImmutable
    {
        return $this->clock->now()->setTimezone(new \DateTimeZone('UTC'));
    }
}

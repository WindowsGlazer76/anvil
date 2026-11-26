<?php

declare(strict_types=1);

namespace App\Entity;

use App\Enum\OrderStatus;
use App\Enum\RequestType;
use App\Repository\ServiceOrderRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * Repair or maintenance order ("Auftrag"). It references its request instead of
 * copying the request data (ADR-004). At most one non-cancelled order per request.
 */
#[ORM\Entity(repositoryClass: ServiceOrderRepository::class)]
#[ORM\Table(name: 'service_order')]
#[ORM\Index(name: 'idx_service_order_status', columns: ['status'])]
#[ORM\Index(name: 'idx_service_order_created_at', columns: ['created_at'])]
#[ORM\UniqueConstraint(
    name: 'uniq_service_order_active_per_request',
    columns: ['service_request_id'],
    // Written exactly as PostgreSQL normalizes the predicate, otherwise
    // Doctrine reports a schema difference on every comparison.
    options: ['where' => "((status)::text <> 'CANCELLED'::text)"],
)]
class ServiceOrder
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 20, unique: true)]
    private string $number;

    #[ORM\ManyToOne(targetEntity: ServiceRequest::class, inversedBy: 'orders')]
    #[ORM\JoinColumn(nullable: false)]
    private ServiceRequest $serviceRequest;

    /** Prices are always EUR (Changes §4). */
    #[ORM\Column(type: Types::DECIMAL, precision: 12, scale: 2)]
    private string $estimatedPrice;

    #[ORM\Column(length: 40)]
    private string $inboundTrackingNumber;

    #[ORM\Column(length: 25)]
    private string $inboundLabelInvoiceNumber;

    /** Terms version valid when the order was created (ADR-009). */
    #[ORM\Column(length: 10)]
    private string $termsVersion;

    #[ORM\Column(length: 20, enumType: OrderStatus::class)]
    private OrderStatus $status = OrderStatus::Open;

    #[ORM\Column(type: Types::DATETIMETZ_IMMUTABLE)]
    private \DateTimeImmutable $createdAt;

    /** @var Collection<int, OrderCompletion> */
    #[ORM\OneToMany(targetEntity: OrderCompletion::class, mappedBy: 'serviceOrder')]
    #[ORM\OrderBy(['createdAt' => 'DESC'])]
    private Collection $completions;

    public function __construct(
        ServiceRequest $serviceRequest,
        string $number,
        string $estimatedPrice,
        string $inboundTrackingNumber,
        string $inboundLabelInvoiceNumber,
        string $termsVersion,
        \DateTimeImmutable $createdAt,
    ) {
        $this->serviceRequest = $serviceRequest;
        $this->number = $number;
        $this->estimatedPrice = $estimatedPrice;
        $this->inboundTrackingNumber = $inboundTrackingNumber;
        $this->inboundLabelInvoiceNumber = $inboundLabelInvoiceNumber;
        $this->termsVersion = $termsVersion;
        $this->createdAt = $createdAt;
        $this->completions = new ArrayCollection();
        $serviceRequest->addOrder($this);
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getNumber(): string
    {
        return $this->number;
    }

    public function getServiceRequest(): ServiceRequest
    {
        return $this->serviceRequest;
    }

    public function getType(): RequestType
    {
        return $this->serviceRequest->getType();
    }

    public function getEstimatedPrice(): string
    {
        return $this->estimatedPrice;
    }

    public function getInboundTrackingNumber(): string
    {
        return $this->inboundTrackingNumber;
    }

    public function getInboundLabelInvoiceNumber(): string
    {
        return $this->inboundLabelInvoiceNumber;
    }

    public function getTermsVersion(): string
    {
        return $this->termsVersion;
    }

    public function getStatus(): OrderStatus
    {
        return $this->status;
    }

    public function setStatus(OrderStatus $status): void
    {
        $this->status = $status;
    }

    public function isOpen(): bool
    {
        return OrderStatus::Open === $this->status;
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }

    /**
     * @return Collection<int, OrderCompletion>
     */
    public function getCompletions(): Collection
    {
        return $this->completions;
    }

    public function addCompletion(OrderCompletion $completion): void
    {
        if (!$this->completions->contains($completion)) {
            $this->completions->add($completion);
        }
    }
}

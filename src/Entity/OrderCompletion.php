<?php

declare(strict_types=1);

namespace App\Entity;

use App\Enum\CompletionStatus;
use App\Repository\OrderCompletionRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * Order completion ("Auftragsabschluss", number AA-…). Not an invoice (Changes §7).
 * At most one non-cancelled completion per order.
 */
#[ORM\Entity(repositoryClass: OrderCompletionRepository::class)]
#[ORM\Table(name: 'order_completion')]
#[ORM\Index(name: 'idx_order_completion_status', columns: ['status'])]
#[ORM\Index(name: 'idx_order_completion_created_at', columns: ['created_at'])]
#[ORM\UniqueConstraint(
    name: 'uniq_order_completion_active_per_order',
    columns: ['service_order_id'],
    // Written exactly as PostgreSQL normalizes the predicate, otherwise
    // Doctrine reports a schema difference on every comparison.
    options: ['where' => "((status)::text <> 'CANCELLED'::text)"],
)]
class OrderCompletion
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 20, unique: true)]
    private string $number;

    #[ORM\ManyToOne(targetEntity: ServiceOrder::class, inversedBy: 'completions')]
    #[ORM\JoinColumn(nullable: false)]
    private ServiceOrder $serviceOrder;

    /** Actual final price in EUR (Changes §8 C). */
    #[ORM\Column(type: Types::DECIMAL, precision: 12, scale: 2)]
    private string $finalPrice;

    #[ORM\Column(length: 40)]
    private string $returnTrackingNumber;

    #[ORM\Column(length: 25)]
    private string $returnLabelInvoiceNumber;

    #[ORM\Column(length: 20, enumType: CompletionStatus::class)]
    private CompletionStatus $status = CompletionStatus::Completed;

    #[ORM\Column(type: Types::DATETIMETZ_IMMUTABLE)]
    private \DateTimeImmutable $createdAt;

    public function __construct(
        ServiceOrder $serviceOrder,
        string $number,
        string $finalPrice,
        string $returnTrackingNumber,
        string $returnLabelInvoiceNumber,
        \DateTimeImmutable $createdAt,
    ) {
        $this->serviceOrder = $serviceOrder;
        $this->number = $number;
        $this->finalPrice = $finalPrice;
        $this->returnTrackingNumber = $returnTrackingNumber;
        $this->returnLabelInvoiceNumber = $returnLabelInvoiceNumber;
        $this->createdAt = $createdAt;
        $serviceOrder->addCompletion($this);
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getNumber(): string
    {
        return $this->number;
    }

    public function getServiceOrder(): ServiceOrder
    {
        return $this->serviceOrder;
    }

    public function getFinalPrice(): string
    {
        return $this->finalPrice;
    }

    public function getReturnTrackingNumber(): string
    {
        return $this->returnTrackingNumber;
    }

    public function getReturnLabelInvoiceNumber(): string
    {
        return $this->returnLabelInvoiceNumber;
    }

    public function getStatus(): CompletionStatus
    {
        return $this->status;
    }

    public function setStatus(CompletionStatus $status): void
    {
        $this->status = $status;
    }

    public function isActive(): bool
    {
        return CompletionStatus::Completed === $this->status;
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }
}

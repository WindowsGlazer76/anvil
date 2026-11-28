<?php

declare(strict_types=1);

namespace App\Entity;

use App\Enum\RequestStatus;
use App\Enum\RequestType;
use App\Repository\ServiceRequestRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Repair or maintenance request ("Antrag"), see ADR-004 and Changes §8.
 */
#[ORM\Entity(repositoryClass: ServiceRequestRepository::class)]
#[ORM\Table(name: 'service_request')]
#[ORM\Index(name: 'idx_service_request_status', columns: ['status'])]
#[ORM\Index(name: 'idx_service_request_created_at', columns: ['created_at'])]
class ServiceRequest
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 20, unique: true)]
    private string $number;

    #[ORM\Column(length: 20, enumType: RequestType::class)]
    private RequestType $type;

    #[ORM\Column(length: 50)]
    #[Assert\NotBlank]
    #[Assert\Length(max: 50)]
    private ?string $device = null;

    #[ORM\Column(length: 1000)]
    #[Assert\NotBlank]
    #[Assert\Length(max: 1000)]
    private ?string $description = null;

    #[ORM\OneToOne(targetEntity: ContactForm::class, inversedBy: 'serviceRequest')]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    #[Assert\Valid]
    private ContactForm $contactForm;

    #[ORM\Column(length: 20, enumType: RequestStatus::class)]
    private RequestStatus $status = RequestStatus::Open;

    #[ORM\Column(type: Types::DATETIMETZ_IMMUTABLE)]
    private \DateTimeImmutable $createdAt;

    /** @var Collection<int, ServiceOrder> */
    #[ORM\OneToMany(targetEntity: ServiceOrder::class, mappedBy: 'serviceRequest')]
    #[ORM\OrderBy(['createdAt' => 'DESC'])]
    private Collection $orders;

    /** @var Collection<int, RequestImage> */
    #[ORM\OneToMany(targetEntity: RequestImage::class, mappedBy: 'serviceRequest')]
    #[ORM\OrderBy(['position' => 'ASC'])]
    private Collection $images;

    public function __construct(RequestType $type, ContactForm $contactForm)
    {
        $this->type = $type;
        $this->contactForm = $contactForm;
        $contactForm->setServiceRequest($this);
        $this->orders = new ArrayCollection();
        $this->images = new ArrayCollection();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getNumber(): string
    {
        return $this->number;
    }

    public function register(string $number, \DateTimeImmutable $createdAt): void
    {
        $this->number = $number;
        $this->createdAt = $createdAt;
    }

    public function getType(): RequestType
    {
        return $this->type;
    }

    public function getDevice(): ?string
    {
        return $this->device;
    }

    public function setDevice(?string $device): void
    {
        $this->device = $device;
    }

    public function getDescription(): ?string
    {
        return $this->description;
    }

    public function setDescription(?string $description): void
    {
        $this->description = $description;
    }

    public function getContactForm(): ContactForm
    {
        return $this->contactForm;
    }

    public function getStatus(): RequestStatus
    {
        return $this->status;
    }

    public function setStatus(RequestStatus $status): void
    {
        $this->status = $status;
    }

    public function isOpen(): bool
    {
        return RequestStatus::Open === $this->status;
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }

    /**
     * @return Collection<int, ServiceOrder>
     */
    public function getOrders(): Collection
    {
        return $this->orders;
    }

    public function addOrder(ServiceOrder $order): void
    {
        if (!$this->orders->contains($order)) {
            $this->orders->add($order);
        }
    }

    /**
     * @return Collection<int, RequestImage>
     */
    public function getImages(): Collection
    {
        return $this->images;
    }

    public function addImage(RequestImage $image): void
    {
        if (!$this->images->contains($image)) {
            $this->images->add($image);
        }
    }
}

<?php

declare(strict_types=1);

namespace App\Entity;

use App\Enum\ContactSource;
use App\Repository\ContactFormRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Customer contact data. Every submitted request creates its own contact form,
 * there is no customer master record (Changes §3).
 */
#[ORM\Entity(repositoryClass: ContactFormRepository::class)]
#[ORM\Table(name: 'contact_form')]
#[ORM\Index(name: 'idx_contact_form_created_at', columns: ['created_at'])]
class ContactForm
{
    /** Validation group for the standalone page /kontakt, where the message is required (Changes §5). */
    public const GROUP_CONTACT_PAGE = 'contact_page';

    private const PHONE_PATTERN = '/^\+?[0-9 ()\/-]{4,25}$/';

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 20, unique: true)]
    private string $number;

    #[ORM\Column(length: 100)]
    #[Assert\NotBlank]
    #[Assert\Length(max: 100)]
    private ?string $firstName = null;

    #[ORM\Column(length: 100)]
    #[Assert\NotBlank]
    #[Assert\Length(max: 100)]
    private ?string $lastName = null;

    #[ORM\Column(length: 150)]
    #[Assert\NotBlank]
    #[Assert\Length(max: 150)]
    private ?string $street = null;

    #[ORM\Column(length: 10)]
    #[Assert\NotBlank]
    #[Assert\Length(max: 10)]
    private ?string $postalCode = null;

    #[ORM\Column(length: 100)]
    #[Assert\NotBlank]
    #[Assert\Length(max: 100)]
    private ?string $city = null;

    #[ORM\Column(length: 50)]
    #[Assert\NotBlank]
    #[Assert\Length(max: 50)]
    private ?string $country = null;

    #[ORM\Column(length: 25)]
    #[Assert\NotBlank]
    #[Assert\Length(max: 25)]
    #[Assert\Regex(pattern: self::PHONE_PATTERN, message: 'validation.phone')]
    private ?string $mobilePhone = null;

    #[ORM\Column(length: 25, nullable: true)]
    #[Assert\Length(max: 25)]
    #[Assert\Regex(pattern: self::PHONE_PATTERN, message: 'validation.phone')]
    private ?string $privatePhone = null;

    #[ORM\Column(length: 254)]
    #[Assert\NotBlank]
    #[Assert\Email]
    #[Assert\Length(max: 254)]
    private ?string $email = null;

    #[ORM\Column(length: 1000, nullable: true)]
    #[Assert\NotBlank(groups: [self::GROUP_CONTACT_PAGE])]
    #[Assert\Length(max: 1000, groups: ['Default', self::GROUP_CONTACT_PAGE])]
    private ?string $message = null;

    #[ORM\Column(length: 10, enumType: ContactSource::class)]
    private ContactSource $source = ContactSource::Web;

    /** Set to NULL after 7 days (Changes §11). */
    #[ORM\Column(length: 45, nullable: true)]
    private ?string $ipAddress = null;

    #[ORM\Column(type: Types::DATETIMETZ_IMMUTABLE)]
    private \DateTimeImmutable $createdAt;

    #[ORM\OneToOne(targetEntity: ServiceRequest::class, mappedBy: 'contactForm')]
    private ?ServiceRequest $serviceRequest = null;

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getNumber(): string
    {
        return $this->number;
    }

    /**
     * Called once by the workflow right before the record is persisted.
     */
    public function register(string $number, ContactSource $source, ?string $ipAddress, \DateTimeImmutable $createdAt): void
    {
        $this->number = $number;
        $this->source = $source;
        $this->ipAddress = ContactSource::Manual === $source ? null : $ipAddress;
        $this->createdAt = $createdAt;
    }

    public function getFirstName(): ?string
    {
        return $this->firstName;
    }

    public function setFirstName(?string $firstName): void
    {
        $this->firstName = $firstName;
    }

    public function getLastName(): ?string
    {
        return $this->lastName;
    }

    public function setLastName(?string $lastName): void
    {
        $this->lastName = $lastName;
    }

    public function getFullName(): string
    {
        return trim($this->firstName.' '.$this->lastName);
    }

    public function getStreet(): ?string
    {
        return $this->street;
    }

    public function setStreet(?string $street): void
    {
        $this->street = $street;
    }

    public function getPostalCode(): ?string
    {
        return $this->postalCode;
    }

    public function setPostalCode(?string $postalCode): void
    {
        $this->postalCode = $postalCode;
    }

    public function getCity(): ?string
    {
        return $this->city;
    }

    public function setCity(?string $city): void
    {
        $this->city = $city;
    }

    public function getCountry(): ?string
    {
        return $this->country;
    }

    public function setCountry(?string $country): void
    {
        $this->country = $country;
    }

    public function getMobilePhone(): ?string
    {
        return $this->mobilePhone;
    }

    public function setMobilePhone(?string $mobilePhone): void
    {
        $this->mobilePhone = $mobilePhone;
    }

    public function getPrivatePhone(): ?string
    {
        return $this->privatePhone;
    }

    public function setPrivatePhone(?string $privatePhone): void
    {
        $this->privatePhone = $privatePhone;
    }

    public function getEmail(): ?string
    {
        return $this->email;
    }

    public function setEmail(?string $email): void
    {
        $this->email = $email;
    }

    public function getMessage(): ?string
    {
        return $this->message;
    }

    public function setMessage(?string $message): void
    {
        $this->message = $message;
    }

    public function getSource(): ContactSource
    {
        return $this->source;
    }

    public function getIpAddress(): ?string
    {
        return $this->ipAddress;
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function getServiceRequest(): ?ServiceRequest
    {
        return $this->serviceRequest;
    }

    public function setServiceRequest(?ServiceRequest $serviceRequest): void
    {
        $this->serviceRequest = $serviceRequest;
    }
}

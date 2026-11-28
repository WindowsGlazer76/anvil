<?php

declare(strict_types=1);

namespace App\Entity;

use App\Repository\RequestImageRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * Photo attached to a request (Changes §8 A, ADR-018). Orders and completions reach
 * the photos through their request, so nothing is copied.
 *
 * The file itself lives in the upload directory under $filename, which follows
 * Changes §8 A: <request number>_<YYYY.MM.DD-hh.mm.ss>_<position>.<extension>.
 */
#[ORM\Entity(repositoryClass: RequestImageRepository::class)]
#[ORM\Table(name: 'request_image')]
#[ORM\UniqueConstraint(name: 'uniq_request_image_position', columns: ['service_request_id', 'position'])]
class RequestImage
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne(targetEntity: ServiceRequest::class, inversedBy: 'images')]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private ServiceRequest $serviceRequest;

    #[ORM\Column(type: Types::SMALLINT)]
    private int $position;

    #[ORM\Column(length: 64, unique: true)]
    private string $filename;

    #[ORM\Column(length: 20)]
    private string $mimeType;

    #[ORM\Column]
    private int $size;

    #[ORM\Column(type: Types::DATETIMETZ_IMMUTABLE)]
    private \DateTimeImmutable $createdAt;

    public function __construct(ServiceRequest $serviceRequest, int $position, string $filename, string $mimeType, int $size, \DateTimeImmutable $createdAt)
    {
        $this->serviceRequest = $serviceRequest;
        $this->position = $position;
        $this->filename = $filename;
        $this->mimeType = $mimeType;
        $this->size = $size;
        $this->createdAt = $createdAt;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getServiceRequest(): ServiceRequest
    {
        return $this->serviceRequest;
    }

    public function getPosition(): int
    {
        return $this->position;
    }

    public function getFilename(): string
    {
        return $this->filename;
    }

    public function getMimeType(): string
    {
        return $this->mimeType;
    }

    public function getSize(): int
    {
        return $this->size;
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }
}

<?php

declare(strict_types=1);

namespace App\Entity;

use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * Daily counter per number prefix (ADR-005). Only written by
 * App\Numbering\NumberGenerator with an atomic upsert, never through the ORM.
 * Mapped as an entity so that Doctrine Migrations manages the table.
 */
#[ORM\Entity]
#[ORM\Table(name: 'number_counter')]
#[ORM\UniqueConstraint(name: 'uniq_number_counter_prefix_date', columns: ['prefix', 'counter_date'])]
class NumberCounter
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 10)]
    private string $prefix;

    #[ORM\Column(type: Types::DATE_IMMUTABLE)]
    private \DateTimeImmutable $counterDate;

    #[ORM\Column]
    private int $currentValue;

    private function __construct()
    {
    }
}

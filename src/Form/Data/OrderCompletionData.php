<?php

declare(strict_types=1);

namespace App\Form\Data;

use Symfony\Component\Validator\Constraints as Assert;

/**
 * Input for "Auftragsabschluss" (Changes §8 C).
 */
final class OrderCompletionData
{
    /** EUR, NUMERIC(12,2) (Changes §4). */
    #[Assert\NotBlank]
    #[Assert\PositiveOrZero]
    #[Assert\LessThan(10000000000)]
    public ?string $finalPrice = null;

    #[Assert\NotBlank]
    #[Assert\Length(max: 40)]
    public ?string $returnTrackingNumber = null;

    #[Assert\NotBlank]
    #[Assert\Length(max: 25)]
    public ?string $returnLabelInvoiceNumber = null;
}

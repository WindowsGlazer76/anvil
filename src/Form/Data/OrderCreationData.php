<?php

declare(strict_types=1);

namespace App\Form\Data;

use Symfony\Component\Validator\Constraints as Assert;

/**
 * Input for "Auftrag erstellen" (Changes §8 B).
 */
final class OrderCreationData
{
    /** EUR, NUMERIC(12,2) (Changes §4). */
    #[Assert\NotBlank]
    #[Assert\PositiveOrZero]
    #[Assert\LessThan(10000000000)]
    public ?string $estimatedPrice = null;

    #[Assert\NotBlank]
    #[Assert\Length(max: 40)]
    public ?string $inboundTrackingNumber = null;

    #[Assert\NotBlank]
    #[Assert\Length(max: 25)]
    public ?string $inboundLabelInvoiceNumber = null;
}

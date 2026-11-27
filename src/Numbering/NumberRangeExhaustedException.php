<?php

declare(strict_types=1);

namespace App\Numbering;

/**
 * Thrown when more than 9999 numbers would be issued for one prefix on one day.
 */
final class NumberRangeExhaustedException extends \RuntimeException
{
    public function __construct(string $prefix, \DateTimeImmutable $date)
    {
        parent::__construct(\sprintf('Number range for prefix "%s" on %s is exhausted.', $prefix, $date->format('Y-m-d')));
    }
}

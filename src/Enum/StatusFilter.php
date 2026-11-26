<?php

declare(strict_types=1);

namespace App\Enum;

/**
 * List filters in the admin area (Changes §9):
 * "Offen" = OPEN, "Abgeschlossen" = CONVERTED / COMPLETED, "Storno" = CANCELLED.
 */
enum StatusFilter: string
{
    case All = 'alle';
    case Open = 'offen';
    case Done = 'abgeschlossen';
    case Cancelled = 'storno';

    public static function fromQuery(?string $value): self
    {
        return self::tryFrom((string) $value) ?? self::All;
    }

    public function translationKey(): string
    {
        return 'filter.'.strtolower($this->name);
    }
}

<?php

declare(strict_types=1);

namespace App\Enum;

/**
 * Repair and maintenance share one table, distinguished by this type (ADR-004).
 */
enum RequestType: string
{
    case Repair = 'REPAIR';
    case Maintenance = 'MAINTENANCE';

    public function requestPrefix(): string
    {
        return match ($this) {
            self::Repair => 'AN-R',
            self::Maintenance => 'AN-W',
        };
    }

    public function orderPrefix(): string
    {
        return match ($this) {
            self::Repair => 'AU-R',
            self::Maintenance => 'AU-W',
        };
    }

    /**
     * German URL segment (ADR-010 / ADR-011).
     */
    public function slug(): string
    {
        return match ($this) {
            self::Repair => 'reparatur',
            self::Maintenance => 'wartung',
        };
    }

    public static function fromSlug(string $slug): self
    {
        foreach (self::cases() as $case) {
            if ($case->slug() === $slug) {
                return $case;
            }
        }

        throw new \ValueError(\sprintf('Unknown request type slug "%s".', $slug));
    }

    public function translationKey(): string
    {
        return 'request_type.'.strtolower($this->value);
    }
}

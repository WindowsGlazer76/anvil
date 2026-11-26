<?php

declare(strict_types=1);

namespace App\Enum;

enum OrderStatus: string
{
    case Open = 'OPEN';
    case Completed = 'COMPLETED';
    case Cancelled = 'CANCELLED';

    public function translationKey(): string
    {
        return 'status.order.'.strtolower($this->value);
    }
}

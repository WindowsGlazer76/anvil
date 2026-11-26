<?php

declare(strict_types=1);

namespace App\Enum;

enum RequestStatus: string
{
    case Open = 'OPEN';
    case Converted = 'CONVERTED';
    case Cancelled = 'CANCELLED';

    public function translationKey(): string
    {
        return 'status.request.'.strtolower($this->value);
    }
}

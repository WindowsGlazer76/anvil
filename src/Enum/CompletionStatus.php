<?php

declare(strict_types=1);

namespace App\Enum;

enum CompletionStatus: string
{
    case Completed = 'COMPLETED';
    case Cancelled = 'CANCELLED';

    public function translationKey(): string
    {
        return 'status.completion.'.strtolower($this->value);
    }
}

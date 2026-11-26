<?php

declare(strict_types=1);

namespace App\Enum;

enum ContactSource: string
{
    /** Submitted by a customer through the public website. */
    case Web = 'WEB';
    /** Entered by the company in the admin area (no IP address). */
    case Manual = 'MANUAL';
}

<?php

declare(strict_types=1);

namespace App\Retention;

/**
 * Result of one retention run. In a dry run the numbers say what would be affected.
 */
final readonly class RetentionReport
{
    public function __construct(
        public int $deletedRequests,
        public int $deletedStandaloneContactForms,
        public int $anonymizedIpAddresses,
        public bool $dryRun,
    ) {
    }

    public function isEmpty(): bool
    {
        return 0 === $this->anonymizedIpAddresses + $this->deletedRequests + $this->deletedStandaloneContactForms;
    }
}

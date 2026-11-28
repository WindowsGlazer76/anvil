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
        public int $deletedImages = 0,
        public int $deletedOrphanedImageFiles = 0,
    ) {
    }

    public function isEmpty(): bool
    {
        return 0 === $this->anonymizedIpAddresses + $this->deletedRequests + $this->deletedStandaloneContactForms
            + $this->deletedImages + $this->deletedOrphanedImageFiles;
    }
}

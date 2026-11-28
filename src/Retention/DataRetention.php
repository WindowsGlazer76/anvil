<?php

declare(strict_types=1);

namespace App\Retention;

use App\Upload\RequestImageStorage;
use Doctrine\DBAL\Connection;

/**
 * Retention rules from Changes §11, measured from created_at:
 *
 *  - IP addresses are set to NULL after 7 days.
 *  - Unprocessed requests (status OPEN and never an order) are deleted after
 *    30 days together with their contact form.
 *  - Standalone contact forms (no request) are deleted after 30 days.
 *  - Photos of deleted requests are deleted with them (ADR-018).
 *  - Everything else is kept.
 *
 * Plain SQL on purpose: these are set-based operations on possibly many rows,
 * loading every row into the ORM would gain nothing.
 */
final class DataRetention
{
    public const IP_RETENTION = '7 days';
    public const UNPROCESSED_RETENTION = '30 days';

    /**
     * Image files without a database record are only removed once they are this old,
     * so a request that is being saved right now keeps its files (ADR-018).
     */
    public const ORPHAN_GRACE_PERIOD = '1 hour';

    /** Requests that count as unprocessed and expired; alias r = service_request. */
    private const UNPROCESSED_REQUEST = <<<'SQL'
        r.status = 'OPEN'
        AND r.created_at < :cutoff
        AND NOT EXISTS (SELECT 1 FROM service_order o WHERE o.service_request_id = r.id)
        SQL;

    public function __construct(
        private readonly Connection $connection,
        private readonly RequestImageStorage $imageStorage,
    ) {
    }

    /**
     * Applies all rules in one transaction. A dry run executes exactly the same
     * statements and rolls them back, so its numbers are precise.
     *
     * Photo files of deleted requests are removed only after the commit: if the
     * transaction fails, the records stay and so do their files.
     */
    public function apply(\DateTimeImmutable $now, bool $dryRun = false): RetentionReport
    {
        $ipCutoff = $this->cutoff($now, self::IP_RETENTION);
        $deleteCutoff = $this->cutoff($now, self::UNPROCESSED_RETENTION);

        $this->connection->beginTransaction();

        try {
            // Read before deleting: the image rows disappear via ON DELETE CASCADE.
            $imageFiles = $this->imagesOfUnprocessedRequests($deleteCutoff);

            // Deletions first, so the IP count only contains rows that are kept.
            $deletedRequests = $this->deleteUnprocessedRequests($deleteCutoff);
            $deletedStandaloneContactForms = $this->deleteStandaloneContactForms($deleteCutoff);
            $anonymizedIpAddresses = $this->anonymizeIpAddresses($ipCutoff);
        } catch (\Throwable $exception) {
            $this->connection->rollBack();

            throw $exception;
        }

        $dryRun ? $this->connection->rollBack() : $this->connection->commit();

        if (!$dryRun) {
            foreach ($imageFiles as $filename) {
                $this->imageStorage->delete($filename);
            }
        }

        return new RetentionReport(
            deletedRequests: $deletedRequests,
            deletedStandaloneContactForms: $deletedStandaloneContactForms,
            anonymizedIpAddresses: $anonymizedIpAddresses,
            dryRun: $dryRun,
            deletedImages: \count($imageFiles),
            deletedOrphanedImageFiles: $this->deleteOrphanedImageFiles($now, $dryRun),
        );
    }

    /**
     * @return list<string> file names
     */
    private function imagesOfUnprocessedRequests(string $cutoff): array
    {
        $filenames = $this->connection->fetchFirstColumn(
            'SELECT i.filename FROM request_image i JOIN service_request r ON r.id = i.service_request_id WHERE '.self::UNPROCESSED_REQUEST,
            ['cutoff' => $cutoff],
        );

        return array_values(array_filter($filenames, is_string(...)));
    }

    /**
     * Removes files in the upload directory that no record points to, e.g. left over
     * after a crash between moving a file and committing (ADR-018).
     */
    private function deleteOrphanedImageFiles(\DateTimeImmutable $now, bool $dryRun): int
    {
        $known = array_flip(array_filter($this->connection->fetchFirstColumn('SELECT filename FROM request_image'), is_string(...)));
        $graceCutoff = $now->modify('-'.self::ORPHAN_GRACE_PERIOD)->getTimestamp();

        $deleted = 0;
        foreach ($this->imageStorage->list() as $filename => $modifiedAt) {
            if (isset($known[$filename]) || $modifiedAt >= $graceCutoff) {
                continue;
            }
            if (!$dryRun) {
                $this->imageStorage->delete($filename);
            }
            ++$deleted;
        }

        return $deleted;
    }

    /**
     * Deletes the contact forms of unprocessed requests; the requests follow via
     * ON DELETE CASCADE (ADR-004). Returns the number of deleted requests.
     */
    private function deleteUnprocessedRequests(string $cutoff): int
    {
        return (int) $this->connection->executeStatement(
            <<<'SQL'
                DELETE FROM contact_form
                WHERE id IN (SELECT r.contact_form_id FROM service_request r WHERE
                SQL.' '.self::UNPROCESSED_REQUEST.')',
            ['cutoff' => $cutoff],
        );
    }

    private function deleteStandaloneContactForms(string $cutoff): int
    {
        return (int) $this->connection->executeStatement(
            <<<'SQL'
                DELETE FROM contact_form c
                WHERE c.created_at < :cutoff
                  AND NOT EXISTS (SELECT 1 FROM service_request r WHERE r.contact_form_id = c.id)
                SQL,
            ['cutoff' => $cutoff],
        );
    }

    private function anonymizeIpAddresses(string $cutoff): int
    {
        return (int) $this->connection->executeStatement(
            'UPDATE contact_form SET ip_address = NULL WHERE ip_address IS NOT NULL AND created_at < :cutoff',
            ['cutoff' => $cutoff],
        );
    }

    /**
     * ISO 8601 with offset, so PostgreSQL compares it correctly with TIMESTAMPTZ.
     */
    private function cutoff(\DateTimeImmutable $now, string $period): string
    {
        return $now->modify('-'.$period)->format(\DateTimeInterface::ATOM);
    }
}

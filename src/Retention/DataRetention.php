<?php

declare(strict_types=1);

namespace App\Retention;

use Doctrine\DBAL\Connection;

/**
 * Retention rules from Changes §11, measured from created_at:
 *
 *  - IP addresses are set to NULL after 7 days.
 *  - Unprocessed requests (status OPEN and never an order) are deleted after
 *    30 days together with their contact form.
 *  - Standalone contact forms (no request) are deleted after 30 days.
 *  - Everything else is kept.
 *
 * Plain SQL on purpose: these are set-based operations on possibly many rows,
 * loading every row into the ORM would gain nothing.
 */
final class DataRetention
{
    public const IP_RETENTION = '7 days';
    public const UNPROCESSED_RETENTION = '30 days';

    public function __construct(private readonly Connection $connection)
    {
    }

    /**
     * Applies all rules in one transaction. A dry run executes exactly the same
     * statements and rolls them back, so its numbers are precise.
     */
    public function apply(\DateTimeImmutable $now, bool $dryRun = false): RetentionReport
    {
        $ipCutoff = $this->cutoff($now, self::IP_RETENTION);
        $deleteCutoff = $this->cutoff($now, self::UNPROCESSED_RETENTION);

        $this->connection->beginTransaction();

        try {
            // Deletions first, so the IP count only contains rows that are kept.
            $report = new RetentionReport(
                deletedRequests: $this->deleteUnprocessedRequests($deleteCutoff),
                deletedStandaloneContactForms: $this->deleteStandaloneContactForms($deleteCutoff),
                anonymizedIpAddresses: $this->anonymizeIpAddresses($ipCutoff),
                dryRun: $dryRun,
            );
        } catch (\Throwable $exception) {
            $this->connection->rollBack();

            throw $exception;
        }

        $dryRun ? $this->connection->rollBack() : $this->connection->commit();

        return $report;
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
                WHERE id IN (
                    SELECT r.contact_form_id
                    FROM service_request r
                    WHERE r.status = 'OPEN'
                      AND r.created_at < :cutoff
                      AND NOT EXISTS (SELECT 1 FROM service_order o WHERE o.service_request_id = r.id)
                )
                SQL,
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

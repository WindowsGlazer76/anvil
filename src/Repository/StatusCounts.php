<?php

declare(strict_types=1);

namespace App\Repository;

/**
 * Turns the rows of a "status, COUNT(*) GROUP BY status" query into
 * ['OPEN' => 3, 'CANCELLED' => 1, …]. Shared by the repositories that feed the
 * admin dashboard.
 */
final class StatusCounts
{
    /**
     * @param array<mixed> $rows rows with the keys "status" (enum or string) and "total"
     *
     * @return array<string, int>
     */
    public static function fromRows(array $rows): array
    {
        $counts = [];

        foreach ($rows as $row) {
            if (!\is_array($row) || !is_numeric($row['total'] ?? null)) {
                throw new \UnexpectedValueException('Unexpected row in status count query.');
            }

            $status = $row['status'] ?? null;
            if ($status instanceof \BackedEnum) {
                $status = $status->value;
            }
            if (!\is_string($status)) {
                throw new \UnexpectedValueException('Unexpected status in status count query.');
            }

            $counts[$status] = (int) $row['total'];
        }

        return $counts;
    }
}

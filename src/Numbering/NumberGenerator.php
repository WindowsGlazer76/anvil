<?php

declare(strict_types=1);

namespace App\Numbering;

use Doctrine\DBAL\Connection;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Issues readable numbers like AN-R-202611260001 (Changes §7, ADR-005).
 *
 * The counter is incremented with a single atomic upsert. It must run inside the
 * same transaction as the record that receives the number, so a rollback also
 * rolls back the counter and no number is lost or issued twice.
 */
final class NumberGenerator
{
    public const MAX_PER_DAY = 9999;

    private readonly \DateTimeZone $businessTimezone;

    public function __construct(
        private readonly Connection $connection,
        #[Autowire(param: 'app.business_timezone')]
        string $businessTimezone,
    ) {
        $this->businessTimezone = new \DateTimeZone($businessTimezone);
    }

    /**
     * @param \DateTimeImmutable $at Creation time of the record. The date part of the
     *                               number uses the business time zone (Europe/Berlin),
     *                               not UTC, so it matches the date the user sees.
     *
     * @throws NumberRangeExhaustedException when the daily counter for this prefix is used up
     */
    public function next(string $prefix, \DateTimeImmutable $at): string
    {
        if (!$this->connection->isTransactionActive()) {
            throw new \LogicException('Numbers must be generated inside the transaction that stores the record.');
        }

        $localDate = $at->setTimezone($this->businessTimezone);

        $value = $this->connection->fetchOne(
            <<<'SQL'
                INSERT INTO number_counter (prefix, counter_date, current_value)
                VALUES (:prefix, :counterDate, 1)
                ON CONFLICT (prefix, counter_date)
                DO UPDATE SET current_value = number_counter.current_value + 1
                    WHERE number_counter.current_value < :max
                RETURNING current_value
                SQL,
            [
                'prefix' => $prefix,
                'counterDate' => $localDate->format('Y-m-d'),
                'max' => self::MAX_PER_DAY,
            ],
        );

        // No row returned: the WHERE clause blocked the update, the day is full.
        if (false === $value) {
            throw new NumberRangeExhaustedException($prefix, $localDate);
        }

        if (!is_numeric($value)) {
            throw new \UnexpectedValueException('The number counter returned a non-numeric value.');
        }

        return \sprintf('%s-%s%04d', $prefix, $localDate->format('Ymd'), (int) $value);
    }
}

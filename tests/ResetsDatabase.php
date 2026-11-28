<?php

declare(strict_types=1);

namespace App\Tests;

use Doctrine\DBAL\Connection;

/**
 * Empties all application tables before each test.
 */
trait ResetsDatabase
{
    /**
     * Fails if the page shows a raw translation key such as "status.order.open",
     * which happens when a key is missing in translations/messages.de.yaml.
     */
    protected static function assertNoUntranslatedKeys(string $html): void
    {
        $text = strip_tags((string) preg_replace('#<(script|style)\b.*?</\1>#s', '', $html));

        self::assertDoesNotMatchRegularExpression(
            '/\b(?:nav|demo|filter|status|request_type|order_type|source|action|confirm|contact|request|order|completion|form|fix|confirmation|contact_page|legal|customers|list|flash|workflow|admin|validation|honeypot)\.[a-z_][a-z0-9_.-]*/',
            $text,
        );
    }

    /**
     * Single numeric value of a query, e.g. a COUNT(*).
     *
     * @param array<string, mixed> $params
     */
    protected static function fetchInt(Connection $connection, string $sql, array $params = []): int
    {
        $value = $connection->fetchOne($sql, $params);
        self::assertIsNumeric($value, $sql);

        return (int) $value;
    }

    /**
     * Single string value of a query, e.g. a number column.
     *
     * @param array<string, mixed> $params
     */
    protected static function fetchString(Connection $connection, string $sql, array $params = []): string
    {
        $value = $connection->fetchOne($sql, $params);
        self::assertIsString($value, $sql);

        return $value;
    }

    protected static function resetDatabase(Connection $connection): void
    {
        $connection->executeStatement(
            'TRUNCATE request_image, order_completion, service_order, service_request, contact_form, number_counter RESTART IDENTITY CASCADE',
        );
    }
}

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

    protected static function resetDatabase(Connection $connection): void
    {
        $connection->executeStatement(
            'TRUNCATE order_completion, service_order, service_request, contact_form, number_counter RESTART IDENTITY CASCADE',
        );
    }
}

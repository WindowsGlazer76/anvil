<?php

declare(strict_types=1);

namespace App\Tests\Numbering;

use App\Numbering\NumberGenerator;
use App\Numbering\NumberRangeExhaustedException;
use App\Tests\ResetsDatabase;
use Doctrine\DBAL\Connection;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

final class NumberGeneratorTest extends KernelTestCase
{
    use ResetsDatabase;

    private Connection $connection;
    private NumberGenerator $generator;

    protected function setUp(): void
    {
        self::bootKernel();
        $this->connection = self::getContainer()->get(Connection::class);
        $this->generator = self::getContainer()->get(NumberGenerator::class);
        self::resetDatabase($this->connection);
    }

    public function testNumbersAreSequentialPerPrefixAndDay(): void
    {
        $at = new \DateTimeImmutable('2026-11-26 10:00:00', new \DateTimeZone('UTC'));

        $numbers = $this->connection->transactional(fn (): array => [
            $this->generator->next('AN-R', $at),
            $this->generator->next('AN-R', $at),
            $this->generator->next('AN-W', $at),
            $this->generator->next('AN-R', $at->modify('+1 day')),
        ]);

        self::assertSame(
            ['AN-R-202611260001', 'AN-R-202611260002', 'AN-W-202611260001', 'AN-R-202611270001'],
            $numbers,
        );
    }

    public function testDatePartUsesBerlinTimeNotUtc(): void
    {
        // 23:30 UTC on 26 November is already 00:30 on 27 November in Berlin.
        $at = new \DateTimeImmutable('2026-11-26 23:30:00', new \DateTimeZone('UTC'));

        $number = $this->connection->transactional(fn (): string => $this->generator->next('KF', $at));

        self::assertSame('KF-202611270001', $number);
    }

    public function testRollbackAlsoRollsBackTheCounter(): void
    {
        $at = new \DateTimeImmutable('2026-11-26 10:00:00', new \DateTimeZone('UTC'));

        try {
            $this->connection->transactional(function () use ($at): void {
                $this->generator->next('AA', $at);

                throw new \RuntimeException('simulated failure');
            });
        } catch (\RuntimeException) {
        }

        $number = $this->connection->transactional(fn (): string => $this->generator->next('AA', $at));

        self::assertSame('AA-202611260001', $number);
    }

    public function testThrowsWhenTheDailyRangeIsExhausted(): void
    {
        $this->connection->executeStatement(
            "INSERT INTO number_counter (prefix, counter_date, current_value) VALUES ('AU-R', '2026-11-26', 9999)",
        );

        $this->expectException(NumberRangeExhaustedException::class);

        $this->connection->transactional(fn (): string => $this->generator->next(
            'AU-R',
            new \DateTimeImmutable('2026-11-26 10:00:00', new \DateTimeZone('UTC')),
        ));
    }

    public function testRefusesToRunOutsideATransaction(): void
    {
        $this->expectException(\LogicException::class);

        $this->generator->next('KF', new \DateTimeImmutable());
    }
}

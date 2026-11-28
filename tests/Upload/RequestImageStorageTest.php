<?php

declare(strict_types=1);

namespace App\Tests\Upload;

use App\Upload\RequestImageStorage;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * File name format from Changes §8 A.
 */
final class RequestImageStorageTest extends TestCase
{
    #[DataProvider('names')]
    public function testFilenameUsesGermanLocalTimeAndPosition(string $utc, int $position, string $mimeType, string $expected): void
    {
        $storage = new RequestImageStorage(sys_get_temp_dir(), 'Europe/Berlin');

        self::assertSame($expected, $storage->filenameFor('AN-R-202607150001', new \DateTimeImmutable($utc), $position, $mimeType));
    }

    /**
     * @return iterable<string, array{string, int, string, string}>
     */
    public static function names(): iterable
    {
        yield 'summer time (UTC+2)' => ['2026-07-15 08:05:09+00:00', 1, 'image/jpeg', 'AN-R-202607150001_2026.07.15-10.05.09_1.jpg'];
        yield 'winter time (UTC+1)' => ['2026-01-15 08:05:09+00:00', 2, 'image/png', 'AN-R-202607150001_2026.01.15-09.05.09_2.png'];
        yield 'day changes in Germany' => ['2026-07-15 22:30:00+00:00', 3, 'image/webp', 'AN-R-202607150001_2026.07.16-00.30.00_3.webp'];
    }

    public function testUnsupportedTypeIsRejected(): void
    {
        $storage = new RequestImageStorage(sys_get_temp_dir(), 'Europe/Berlin');

        $this->expectException(\InvalidArgumentException::class);
        $storage->filenameFor('AN-R-202607150001', new \DateTimeImmutable(), 1, 'image/gif');
    }
}

<?php

declare(strict_types=1);

namespace App\Tests;

use Symfony\Component\HttpFoundation\File\UploadedFile;

/**
 * Test photos and a clean upload directory (ADR-018).
 */
trait UsesPhotos
{
    /** A valid 1 × 1 pixel PNG. */
    private const PNG_PIXEL = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg==';

    /**
     * A fresh temporary file per call, because storing an upload moves it.
     */
    protected static function photo(string $clientName = 'foto.png', ?string $content = null): UploadedFile
    {
        $path = tempnam(sys_get_temp_dir(), 'anvil-photo-');
        self::assertIsString($path);
        file_put_contents($path, $content ?? base64_decode(self::PNG_PIXEL, true));

        return new UploadedFile($path, $clientName, null, null, true);
    }

    protected static function uploadDir(): string
    {
        return self::getContainer()->getParameter('app.upload_dir');
    }

    /**
     * @return list<string> file names in the upload directory, sorted
     */
    protected static function uploadedFiles(): array
    {
        $files = is_dir(self::uploadDir()) ? array_values(array_diff((array) scandir(self::uploadDir()), ['.', '..'])) : [];
        $files = array_values(array_filter($files, is_string(...)));
        sort($files);

        return $files;
    }

    protected static function resetUploads(): void
    {
        foreach (self::uploadedFiles() as $file) {
            unlink(self::uploadDir().'/'.$file);
        }
    }
}

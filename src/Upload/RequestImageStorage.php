<?php

declare(strict_types=1);

namespace App\Upload;

use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\File\UploadedFile;

/**
 * Stores the photos of requests in a private directory outside public/ (ADR-018).
 * Files are kept unchanged (Changes §8 A); only the name is set by the application.
 */
final class RequestImageStorage
{
    /** Accepted types and the extension the stored file gets. */
    public const EXTENSIONS = [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/webp' => 'webp',
    ];

    public const MAX_IMAGES = 3;
    public const MAX_SIZE = '10M';

    private readonly \DateTimeZone $businessTimezone;

    public function __construct(
        #[Autowire('%app.upload_dir%')]
        private readonly string $directory,
        #[Autowire('%app.business_timezone%')]
        string $businessTimezone,
    ) {
        $this->businessTimezone = new \DateTimeZone($businessTimezone);
    }

    /**
     * Changes §8 A: <request number>_<YYYY.MM.DD-hh.mm.ss>_<position>.<extension>,
     * time of the request in German local time. Dots instead of colons, because colons
     * are not allowed in file names on Windows; the position keeps the names of
     * photos sent together apart.
     */
    public function filenameFor(string $requestNumber, \DateTimeImmutable $createdAt, int $position, string $mimeType): string
    {
        $extension = self::EXTENSIONS[$mimeType] ?? throw new \InvalidArgumentException(\sprintf('Unsupported image type "%s".', $mimeType));

        return \sprintf(
            '%s_%s_%d.%s',
            $requestNumber,
            $createdAt->setTimezone($this->businessTimezone)->format('Y.m.d-H.i.s'),
            $position,
            $extension,
        );
    }

    /**
     * Moves an upload into the storage directory. The MIME type comes from the file
     * content (fileinfo), never from the name or the browser.
     *
     * @return array{mimeType: string, size: int}
     */
    public function store(UploadedFile $file, string $filename): array
    {
        $mimeType = (string) $file->getMimeType();
        $size = (int) $file->getSize();

        if (!isset(self::EXTENSIONS[$mimeType])) {
            throw new \InvalidArgumentException(\sprintf('Unsupported image type "%s".', $mimeType));
        }

        $this->ensureDirectory();
        $moved = $file->move($this->directory, $filename);
        // Personal data: only the owner (PHP-FPM) may read it; backups run as root.
        chmod($moved->getPathname(), 0o600);

        return ['mimeType' => $mimeType, 'size' => $size];
    }

    public function path(string $filename): string
    {
        return $this->directory.'/'.basename($filename);
    }

    public function exists(string $filename): bool
    {
        return is_file($this->path($filename));
    }

    public function delete(string $filename): void
    {
        $path = $this->path($filename);
        if (is_file($path)) {
            unlink($path);
        }
    }

    /**
     * Files in the storage directory with their modification time, for the cleanup
     * of files without a database record.
     *
     * @return array<string, int> file name => mtime
     */
    public function list(): array
    {
        if (!is_dir($this->directory)) {
            return [];
        }

        $files = [];
        foreach (new \DirectoryIterator($this->directory) as $entry) {
            if ($entry->isFile()) {
                $files[$entry->getFilename()] = (int) $entry->getMTime();
            }
        }

        return $files;
    }

    private function ensureDirectory(): void
    {
        if (!is_dir($this->directory) && !mkdir($this->directory, 0o700, true) && !is_dir($this->directory)) {
            throw new \RuntimeException(\sprintf('Upload directory "%s" cannot be created.', $this->directory));
        }
    }
}

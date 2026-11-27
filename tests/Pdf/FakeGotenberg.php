<?php

declare(strict_types=1);

namespace App\Tests\Pdf;

use Symfony\Component\HttpClient\Response\MockResponse;
use Symfony\Contracts\HttpClient\ResponseInterface;

/**
 * Stands in for the Gotenberg service in the test environment
 * (framework.http_client.mock_response_factory). Records the last request.
 */
final class FakeGotenberg
{
    public static ?string $lastUrl = null;
    public static string $lastBody = '';
    public static bool $fail = false;

    public static function reset(): void
    {
        self::$lastUrl = null;
        self::$lastBody = '';
        self::$fail = false;
    }

    /**
     * @param array<string, mixed> $options
     */
    public function __invoke(string $method, string $url, array $options = []): ResponseInterface
    {
        self::$lastUrl = $url;
        self::$lastBody = self::readBody($options['body'] ?? '');

        if (self::$fail) {
            return new MockResponse('Chromium crashed', ['http_code' => 503]);
        }

        return new MockResponse("%PDF-1.4\n% fake document for tests\n", [
            'http_code' => 200,
            'response_headers' => ['Content-Type' => 'application/pdf'],
        ]);
    }

    private static function readBody(mixed $body): string
    {
        if (\is_string($body)) {
            return $body;
        }

        $content = '';
        if ($body instanceof \Closure) {
            while (\is_string($chunk = $body(16384)) && '' !== $chunk) {
                $content .= $chunk;
            }

            return $content;
        }

        if (!is_iterable($body)) {
            throw new \InvalidArgumentException('Unsupported request body.');
        }

        foreach ($body as $chunk) {
            if (\is_string($chunk)) {
                $content .= $chunk;
            }
        }

        return $content;
    }
}

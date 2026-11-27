<?php

declare(strict_types=1);

namespace App\Legal;

use Psr\Clock\ClockInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Versioned terms and conditions (ADR-009).
 *
 * Every version is a Twig file templates/legal/terms/<YYYY-MM-DD>.html.twig whose
 * name is the date it comes into force. Existing files are never edited; a change
 * gets a new file. The current version is the newest one already in force.
 */
final class TermsCatalog
{
    private const VERSION_PATTERN = '/^(\d{4}-\d{2}-\d{2})\.html\.twig$/';

    public function __construct(
        #[Autowire('%kernel.project_dir%/templates/legal/terms')]
        private readonly string $directory,
        #[Autowire(param: 'app.business_timezone')]
        private readonly string $businessTimezone,
        private readonly ClockInterface $clock,
    ) {
    }

    public function currentVersion(): string
    {
        $today = $this->clock->now()->setTimezone(new \DateTimeZone($this->businessTimezone))->format('Y-m-d');

        $inForce = array_filter($this->versions(), static fn (string $version): bool => $version <= $today);

        if ([] === $inForce) {
            throw new \LogicException(\sprintf('No terms version is in force on %s.', $today));
        }

        return max($inForce);
    }

    public function exists(string $version): bool
    {
        return \in_array($version, $this->versions(), true);
    }

    public function templateFor(string $version): string
    {
        if (!$this->exists($version)) {
            throw new \InvalidArgumentException(\sprintf('Unknown terms version "%s".', $version));
        }

        return \sprintf('legal/terms/%s.html.twig', $version);
    }

    /**
     * @return list<string>
     */
    private function versions(): array
    {
        $versions = [];
        foreach (scandir($this->directory) ?: [] as $file) {
            if (1 === preg_match(self::VERSION_PATTERN, $file, $match)) {
                $versions[] = $match[1];
            }
        }

        return $versions;
    }
}

<?php

declare(strict_types=1);

namespace App\Tests\Security;

use App\Security\EnvAdminUserProvider;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Security\Core\Exception\UserNotFoundException;
use Symfony\Component\Security\Core\User\InMemoryUser;

/**
 * Admin login from the environment (ADR-006).
 */
final class EnvAdminUserProviderTest extends TestCase
{
    public function testLoadsTheConfiguredUser(): void
    {
        $user = (new EnvAdminUserProvider('somebody', 'hash'))->loadUserByIdentifier('somebody');

        self::assertSame('somebody', $user->getUserIdentifier());
        self::assertSame('hash', $user->getPassword());
        self::assertSame(['ROLE_ADMIN'], $user->getRoles());
    }

    #[DataProvider('rejected')]
    public function testRejectsEverythingElse(string $username, string $hash, string $identifier): void
    {
        $this->expectException(UserNotFoundException::class);
        (new EnvAdminUserProvider($username, $hash))->loadUserByIdentifier($identifier);
    }

    /**
     * @return iterable<string, array{string, string, string}>
     */
    public static function rejected(): iterable
    {
        yield 'other name' => ['somebody', 'hash', 'admin'];
        yield 'other case' => ['somebody', 'hash', 'Somebody'];
        yield 'no name configured' => ['', 'hash', ''];
        yield 'no password configured' => ['somebody', '', 'somebody'];
    }

    public function testRefreshUsesTheCurrentPasswordHash(): void
    {
        $user = (new EnvAdminUserProvider('somebody', 'new hash'))->refreshUser(new InMemoryUser('somebody', 'old hash', ['ROLE_ADMIN']));

        self::assertSame('new hash', $user->getPassword());
    }

    public function testRefreshRejectsARenamedUser(): void
    {
        $this->expectException(UserNotFoundException::class);
        (new EnvAdminUserProvider('new name', 'hash'))->refreshUser(new InMemoryUser('old name', 'hash', ['ROLE_ADMIN']));
    }
}

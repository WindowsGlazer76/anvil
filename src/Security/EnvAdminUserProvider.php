<?php

declare(strict_types=1);

namespace App\Security;

use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Security\Core\Exception\UnsupportedUserException;
use Symfony\Component\Security\Core\Exception\UserNotFoundException;
use Symfony\Component\Security\Core\User\InMemoryUser;
use Symfony\Component\Security\Core\User\UserInterface;
use Symfony\Component\Security\Core\User\UserProviderInterface;

/**
 * The single admin user (ADR-006). Name and password hash both come from the
 * environment; Symfony's memory provider cannot read the name from there, because
 * it is a configuration key. If either value is empty, nobody can log in.
 *
 * @implements UserProviderInterface<InMemoryUser>
 */
final class EnvAdminUserProvider implements UserProviderInterface
{
    public function __construct(
        #[Autowire(env: 'ADMIN_USERNAME')]
        private readonly string $username,
        #[Autowire(env: 'ADMIN_PASSWORD_HASH')]
        #[\SensitiveParameter]
        private readonly string $passwordHash,
    ) {
    }

    public function loadUserByIdentifier(string $identifier): InMemoryUser
    {
        if ('' === $this->username || '' === $this->passwordHash || $identifier !== $this->username) {
            $exception = new UserNotFoundException('Unknown admin user.');
            $exception->setUserIdentifier($identifier);

            throw $exception;
        }

        return new InMemoryUser($this->username, $this->passwordHash, ['ROLE_ADMIN']);
    }

    /**
     * Reloads the user on every request, so changing the name or the password in the
     * environment ends existing sessions.
     */
    public function refreshUser(UserInterface $user): InMemoryUser
    {
        if (!$user instanceof InMemoryUser) {
            throw new UnsupportedUserException(\sprintf('Unsupported user class "%s".', $user::class));
        }

        return $this->loadUserByIdentifier($user->getUserIdentifier());
    }

    public function supportsClass(string $class): bool
    {
        return InMemoryUser::class === $class;
    }
}

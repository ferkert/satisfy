<?php

namespace Playbloom\Security;

use Symfony\Component\Security\Core\User\PasswordAuthenticatedUserInterface;
use Symfony\Component\Security\Core\User\UserInterface;

/**
 * An account from users.json. Every user may read the package page and use the repository
 * with Composer; only admins may manage it under /admin.
 */
final class User implements UserInterface, PasswordAuthenticatedUserInterface
{
    public function __construct(
        private readonly string $username,
        private readonly string $password,
        private readonly bool $admin = false,
    ) {
    }

    public function getUserIdentifier(): string
    {
        return $this->username;
    }

    public function getPassword(): string
    {
        return $this->password;
    }

    public function isAdmin(): bool
    {
        return $this->admin;
    }

    public function getRoles(): array
    {
        return $this->admin ? ['ROLE_USER', 'ROLE_ADMIN'] : ['ROLE_USER'];
    }

    /**
     * Keeps the password hash out of the session: Symfony compares a CRC32C checksum of it
     * on each request, so a password changed on the console still ends existing sessions.
     *
     * @return array<string, mixed>
     */
    public function __serialize(): array
    {
        return [
            'username' => $this->username,
            'password' => hash('crc32c', $this->password),
            'admin' => $this->admin,
        ];
    }

    /**
     * @param array<string, mixed> $data
     */
    public function __unserialize(array $data): void
    {
        $this->username = $data['username'];
        $this->password = $data['password'];
        $this->admin = $data['admin'];
    }

    #[\Deprecated]
    public function eraseCredentials(): void
    {
    }
}

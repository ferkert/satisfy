<?php

namespace Playbloom\Security;

use PHPMD\Attribute\SuppressWarnings;
use PHPMD\Rule\CleanCode\BooleanArgumentFlag;
use Symfony\Component\Security\Core\User\PasswordAuthenticatedUserInterface;
use Symfony\Component\Security\Core\User\UserInterface;

/**
 * An account from users.json. Every user may read the package page and use the repository
 * with Composer; only admins may manage it under /admin.
 */
final readonly class User implements UserInterface, PasswordAuthenticatedUserInterface
{
    /**
     * Rules for new accounts, shared by the console commands and the admin interface. "." and
     * ".." are no usernames: browsers resolve them as dot-segments in the edit and delete URLs.
     */
    public const string USERNAME_PATTERN = '/^(?!\.{1,2}$)[a-zA-Z0-9._-]+$/D';

    public const int MIN_PASSWORD_LENGTH = 8;

    /**
     * @param bool $admin The admin flag of the account in users.json
     */
    #[SuppressWarnings(BooleanArgumentFlag::class)]
    public function __construct(
        private string $username,
        private string $password,
        private bool $admin = false,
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
     * on each request, so a password changed on the console or under /admin/users still ends
     * existing sessions.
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

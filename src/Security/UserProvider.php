<?php

declare(strict_types=1);

namespace Playbloom\Security;

use Symfony\Component\Security\Core\Exception\UserNotFoundException;
use Symfony\Component\Security\Core\User\InMemoryUser;
use Symfony\Component\Security\Core\User\UserInterface;
use Symfony\Component\Security\Core\User\UserProviderInterface;

/**
 * @implements UserProviderInterface<User>
 */
class UserProvider implements UserProviderInterface
{
    public function __construct(private readonly UserStore $store)
    {
    }

    public function loadUserByIdentifier(string $identifier): User
    {
        $user = $this->store->find($identifier);
        if (!$user instanceof User) {
            $exception = new UserNotFoundException();
            $exception->setUserIdentifier($identifier);

            throw $exception;
        }

        return $user;
    }

    /**
     * Reloads the user on each request, so removed users and changed passwords or roles take
     * effect in existing sessions. Sessions from before users.json hold an InMemoryUser of the
     * old admin.users provider: "not found" logs them out instead of failing the request.
     */
    public function refreshUser(UserInterface $user): User
    {
        if (!$user instanceof User) {
            $exception = new UserNotFoundException(sprintf('Instances of "%s" are no longer supported.', $user::class));
            $exception->setUserIdentifier($user->getUserIdentifier());

            throw $exception;
        }

        return $this->loadUserByIdentifier($user->getUserIdentifier());
    }

    public function supportsClass(string $class): bool
    {
        return User::class === $class || InMemoryUser::class === $class;
    }
}

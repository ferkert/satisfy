<?php

namespace Playbloom\Tests\Traits;

use Playbloom\Security\User;
use Playbloom\Security\UserStore;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

/**
 * Creates users in the users.json of the test environment (vfs://root/users.json), so call
 * vfsStream::setup() first.
 */
trait UserTrait
{
    protected static function createUser(
        string $username,
        bool $admin = false,
        string $password = 'secret-password',
    ): User {
        $container = self::getContainer();
        $hash = $container->get(UserPasswordHasherInterface::class)
            ->hashPassword(new User($username, '', $admin), $password);
        $user = new User($username, $hash, $admin);
        $container->get(UserStore::class)->save($user);

        return $user;
    }

    protected static function loginAdmin(KernelBrowser $client): User
    {
        $client->loginUser($user = self::createUser('admin', true));

        return $user;
    }
}

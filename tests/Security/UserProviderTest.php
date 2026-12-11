<?php

namespace Ferkert\Tests\Security;

use Ferkert\Security\User;
use Ferkert\Security\UserProvider;
use Ferkert\Security\UserStore;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Security\Core\Exception\UserNotFoundException;
use Symfony\Component\Security\Core\User\InMemoryUser;

class UserProviderTest extends TestCase
{
    public function testRefreshUserLoadsTheUserAgain(): void
    {
        $store = $this->createStub(UserStore::class);
        $store->method('find')->willReturn($reloaded = new User('alice', 'new-hash', true));

        $this->assertSame($reloaded, new UserProvider($store)->refreshUser(new User('alice', 'hash', false)));
    }

    /**
     * Sessions from before users.json hold a user of the old in-memory provider.
     */
    public function testUserOfTheInMemoryProviderIsNotFound(): void
    {
        $provider = new UserProvider($this->createStub(UserStore::class));

        try {
            $provider->refreshUser(new InMemoryUser('admin', 'hash', ['ROLE_ADMIN']));
            $this->fail('An in-memory user must not be refreshed');
        } catch (UserNotFoundException $exception) {
            $this->assertSame('admin', $exception->getUserIdentifier());
            $this->assertStringContainsString(InMemoryUser::class, $exception->getMessage());
        }
    }
}

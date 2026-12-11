<?php

declare(strict_types=1);

namespace Ferkert\Tests\Security;

use Ferkert\Security\User;
use PHPUnit\Framework\Attributes\IgnoreDeprecations;
use PHPUnit\Framework\TestCase;

class UserTest extends TestCase
{
    #[IgnoreDeprecations]
    public function testEraseCredentialsKeepsThePasswordHash(): void
    {
        $user = new User('alice', 'hash', false);

        $user->eraseCredentials();

        $this->assertSame('hash', $user->getPassword());
    }
}

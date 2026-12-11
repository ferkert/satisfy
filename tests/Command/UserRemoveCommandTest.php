<?php

namespace Ferkert\Tests\Command;

use Ferkert\Security\UserStore;
use Ferkert\Tests\Traits\ConsoleTrait;
use Ferkert\Tests\Traits\UserTrait;
use org\bovigo\vfs\vfsStream;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Console\Command\Command;

class UserRemoveCommandTest extends KernelTestCase
{
    use ConsoleTrait;
    use UserTrait;

    protected function setUp(): void
    {
        parent::setUp();
        vfsStream::setup();
    }

    public function testRemovesTheUser(): void
    {
        self::createUser('alice');
        self::createUser('bob');
        $tester = self::createCommandTester('satisfy:user:remove');

        $this->assertSame(Command::SUCCESS, $tester->execute(['username' => 'alice']));

        $this->assertStringContainsString('Removed user "alice".', self::getDisplay($tester));
        $store = self::getContainer()->get(UserStore::class);
        $this->assertNull($store->find('alice'));
        $this->assertNotNull($store->find('bob'));
    }

    public function testFailsForUnknownUser(): void
    {
        self::createUser('bob');
        $tester = self::createCommandTester('satisfy:user:remove');

        $this->assertSame(Command::FAILURE, $tester->execute(['username' => 'alice']));

        $this->assertStringContainsString('There is no user "alice".', self::getDisplay($tester));
        $this->assertNotNull(self::getContainer()->get(UserStore::class)->find('bob'));
    }
}

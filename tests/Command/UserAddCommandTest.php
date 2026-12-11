<?php

namespace Ferkert\Tests\Command;

use Ferkert\Security\User;
use Ferkert\Security\UserStore;
use Ferkert\Tests\Traits\ConsoleTrait;
use Ferkert\Tests\Traits\UserTrait;
use org\bovigo\vfs\vfsStream;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Helper\QuestionHelper;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

class UserAddCommandTest extends KernelTestCase
{
    use ConsoleTrait;
    use UserTrait;

    protected function setUp(): void
    {
        parent::setUp();
        vfsStream::setup();
        // read the hidden answers from the input of the tester, not from the terminal
        QuestionHelper::disableStty();
    }

    public function testAddsUserWithTheHashOfThePassword(): void
    {
        $tester = self::createCommandTester('satisfy:user:add');
        $tester->setInputs(['secret-password', 'secret-password']);

        $this->assertSame(Command::SUCCESS, $tester->execute(['username' => 'alice']));

        $this->assertStringContainsString('Added user "alice".', self::getDisplay($tester));
        $user = $this->findUser('alice');
        $this->assertFalse($user->isAdmin());
        $this->assertTrue($this->getHasher()->isPasswordValid($user, 'secret-password'));
    }

    public function testReplacesThePasswordAndTheRoleOfExistingUser(): void
    {
        self::createUser('alice', false, 'old-password');
        $tester = self::createCommandTester('satisfy:user:add');
        $tester->setInputs(['new-password', 'new-password']);

        $this->assertSame(Command::SUCCESS, $tester->execute(['username' => 'alice', '--admin' => true]));

        $this->assertStringContainsString('Updated admin "alice".', self::getDisplay($tester));
        $user = $this->findUser('alice');
        $this->assertTrue($user->isAdmin());
        $this->assertTrue($this->getHasher()->isPasswordValid($user, 'new-password'));
    }

    public function testAsksAgainForTooShortPassword(): void
    {
        $tester = self::createCommandTester('satisfy:user:add');
        $tester->setInputs(['short', 'secret-password', 'secret-password']);

        $this->assertSame(Command::SUCCESS, $tester->execute(['username' => 'alice']));

        $this->assertStringContainsString('The password must have at least 8 characters.', self::getDisplay($tester));
        $this->assertTrue($this->getHasher()->isPasswordValid($this->findUser('alice'), 'secret-password'));
    }

    public function testGivesUpAfterThreeTooShortPasswords(): void
    {
        $tester = self::createCommandTester('satisfy:user:add');
        $tester->setInputs(['short', 'short', 'short', 'secret-password']);

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('The password must have at least 8 characters.');

        $tester->execute(['username' => 'alice']);
    }

    public function testFailsIfTheRepeatedPasswordDiffers(): void
    {
        $tester = self::createCommandTester('satisfy:user:add');
        $tester->setInputs(['secret-password', 'other-password']);

        $this->assertSame(Command::FAILURE, $tester->execute(['username' => 'alice']));

        $this->assertStringContainsString('The passwords do not match.', self::getDisplay($tester));
        $this->assertNull(self::getContainer()->get(UserStore::class)->find('alice'));
    }

    #[DataProvider('invalidUsernames')]
    public function testRejectsInvalidUsername(string $username): void
    {
        $tester = self::createCommandTester('satisfy:user:add');

        $this->assertSame(Command::INVALID, $tester->execute(['username' => $username]));

        $this->assertStringContainsString('The username may only contain letters', self::getDisplay($tester));
    }

    /**
     * @return array<string, array{string}>
     */
    public static function invalidUsernames(): array
    {
        return [
            'slash' => ['acme/alice'],
            'space' => ['alice smith'],
            'dot-segment' => ['..'],
        ];
    }

    public function testNeedsInteractiveTerminal(): void
    {
        $tester = self::createCommandTester('satisfy:user:add');

        $this->assertSame(Command::FAILURE, $tester->execute(['username' => 'alice'], ['interactive' => false]));

        $this->assertStringContainsString('needs an interactive terminal', self::getDisplay($tester));
        $this->assertNull(self::getContainer()->get(UserStore::class)->find('alice'));
    }

    private function findUser(string $username): User
    {
        $user = self::getContainer()->get(UserStore::class)->find($username);
        $this->assertInstanceOf(User::class, $user);

        return $user;
    }

    private function getHasher(): UserPasswordHasherInterface
    {
        return self::getContainer()->get(UserPasswordHasherInterface::class);
    }
}

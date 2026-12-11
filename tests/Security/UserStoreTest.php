<?php

namespace Ferkert\Tests\Security;

use Ferkert\Security\User;
use Ferkert\Security\UserStore;
use org\bovigo\vfs\vfsStream;
use org\bovigo\vfs\vfsStreamDirectory;
use org\bovigo\vfs\vfsStreamFile;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Filesystem\Exception\IOException;
use Symfony\Component\Lock\LockFactory;
use Symfony\Component\Lock\SharedLockInterface;
use Symfony\Component\Lock\Store\InMemoryStore;

class UserStoreTest extends TestCase
{
    private vfsStreamDirectory $root;

    protected function setUp(): void
    {
        $this->root = vfsStream::setup();
    }

    public function testRelativeFilenameIsInTheProjectDirAndOnlyReadableByTheOwner(): void
    {
        $store = $this->createStore('users.json');

        $store->save(new User('alice', 'hash', true));

        /** @var vfsStreamFile $file */
        $file = $this->root->getChild('users.json');
        $this->assertSame(0600, $file->getPermissions());
        $this->assertSame(
            "{\n    \"alice\": {\n        \"password\": \"hash\",\n        \"admin\": true\n    }\n}\n",
            $file->getContent(),
        );
        $this->assertEquals(['alice' => new User('alice', 'hash', true)], $store->all());
    }

    public function testRemovingAnUnknownUserWritesNothing(): void
    {
        $this->assertFalse($this->createStore()->remove('alice'));
        $this->assertFalse($this->root->hasChild('users.json'));
    }

    public function testChangeFailsWithoutTheLock(): void
    {
        $lock = $this->createStub(SharedLockInterface::class);
        $lock->method('acquire')->willReturn(false);
        $lockFactory = $this->createStub(LockFactory::class);
        $lockFactory->method('createLock')->willReturn($lock);
        $store = new UserStore('users.json', $this->root->url(), $lockFactory);

        $this->expectException(IOException::class);
        $this->expectExceptionMessage('Cannot acquire the lock for the users file.');

        $store->save(new User('alice', 'hash', false));
    }

    public function testEmptyFileHasNoUsers(): void
    {
        vfsStream::newFile('users.json')->at($this->root)->setContent(" \n");

        $this->assertSame([], $this->createStore()->all());
    }

    public function testUnreadableFileFails(): void
    {
        vfsStream::newFile('users.json', 0000)->at($this->root)->setContent('{}');
        // only the exception matters, not the warning of file_get_contents()
        set_error_handler(static fn (): bool => true);

        try {
            $this->expectException(IOException::class);
            $this->expectExceptionMessage('Cannot read the users file "vfs://root/users.json".');

            $this->createStore()->all();
        } finally {
            restore_error_handler();
        }
    }

    #[DataProvider('invalidFiles')]
    public function testInvalidFileFails(string $content, string $message): void
    {
        vfsStream::newFile('users.json')->at($this->root)->setContent($content);

        $this->expectException(\UnexpectedValueException::class);
        $this->expectExceptionMessage($message);

        $this->createStore()->all();
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function invalidFiles(): array
    {
        $noObject = 'The users file "vfs://root/users.json" must contain a JSON object.';
        $invalidEntry = 'Invalid entry for user "alice" in "vfs://root/users.json".';

        return [
            'string' => ['"alice"', $noObject],
            'number' => ['1', $noObject],
            'entry without password' => ['{"alice": {"admin": true}}', $invalidEntry],
            'entry that is no object' => ['{"alice": "hash"}', $invalidEntry],
        ];
    }

    #[DataProvider('servedFiles')]
    public function testFileInTheServedDirectoriesIsRefused(string $filename, string $directory): void
    {
        $this->expectException(\LogicException::class);
        $this->expectExceptionMessage(
            sprintf('The users file "vfs://root/%s" must not be inside "%s".', $filename, $directory),
        );

        $this->createStore($filename)->all();
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function servedFiles(): array
    {
        return [
            'document root' => ['public/users.json', 'public'],
            'output directory' => ['var/repository/users.json', 'var/repository'],
        ];
    }

    private function createStore(string $filename = 'users.json'): UserStore
    {
        return new UserStore($filename, $this->root->url(), new LockFactory(new InMemoryStore()));
    }
}

<?php

namespace Ferkert\Tests\Service;

use Ferkert\Model\Configuration;
use Ferkert\Model\Repository;
use Ferkert\Persister\JsonPersister;
use Ferkert\Service\Manager;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Filesystem\Exception\IOException;
use Symfony\Component\Lock\LockFactory;
use Symfony\Component\Lock\Store\InMemoryStore;

class ManagerTest extends TestCase
{
    private LockFactory $lockFactory;

    protected function setUp(): void
    {
        $this->lockFactory = new LockFactory(new InMemoryStore());
    }

    public function testAddAllAddsEveryRepositoryAndSavesOnce(): void
    {
        $configuration = new Configuration();
        $persister = $this->createMock(JsonPersister::class);
        $persister->method('load')->willReturn($configuration);
        $persister->expects($this->once())->method('flush')->with($configuration);
        $manager = new Manager($this->lockFactory, $persister);

        $foo = new Repository('https://example.com/foo.git');
        $bar = new Repository('https://example.com/bar.git');
        $manager->addAll([$foo, $bar]);

        $this->assertSame([$foo->getId() => $foo, $bar->getId() => $bar], $manager->getRepositories()->getArrayCopy());
        $this->assertTrue($this->lockFactory->createLock('satis')->acquire(), 'The manager releases the lock');
    }

    public function testUpdateOfUnknownRepositoryFails(): void
    {
        $persister = $this->createMock(JsonPersister::class);
        $persister->method('load')->willReturn(new Configuration());
        $persister->expects($this->never())->method('flush');
        $manager = new Manager($this->lockFactory, $persister);

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('Unknown repository');

        $manager->update(new Repository('https://example.com/foo.git'), new Repository('https://example.com/bar.git'));
    }

    public function testChangeFailsWhileTheConfigurationIsLocked(): void
    {
        $persister = $this->createMock(JsonPersister::class);
        $persister->expects($this->never())->method('flush');
        $manager = new Manager($this->lockFactory, $persister);
        $lock = $this->lockFactory->createLock('satis');
        $lock->acquire();

        $this->expectException(IOException::class);
        $this->expectExceptionMessage('Cannot acquire lock for satis configuration file');

        $manager->add(new Repository('https://example.com/foo.git'));
    }
}

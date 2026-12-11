<?php

namespace Ferkert\Tests\Runner;

use Ferkert\Event\BuildEvent;
use Ferkert\Model\Repository;
use Ferkert\Process\ProcessFactory;
use Ferkert\Runner\SatisBuildRunner;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Lock\LockFactory;
use Symfony\Component\Lock\Store\InMemoryStore;
use Symfony\Component\Process\Exception\RuntimeException;
use Symfony\Component\Process\Process;

class SatisBuildRunnerTest extends TestCase
{
    private const array COMMAND = [
        'bin/satis',
        'build',
        'satis.json',
        'var/repository',
        '--skip-errors',
        '--no-ansi',
        '--verbose',
    ];

    private LockFactory $lockFactory;

    protected function setUp(): void
    {
        $this->lockFactory = new LockFactory(new InMemoryStore());
    }

    public function testRunYieldsTheCommandLineTheOutputAndTheExitCode(): void
    {
        $process = $this->createMock(Process::class);
        $process->expects($this->once())->method('start');
        $process->method('getCommandLine')->willReturn("'bin/satis' 'build'");
        $process->method('getIterator')->willReturn((static function (): \Generator {
            yield "Scanning packages\n";
            // blank output and the backspaces of progress bars are no lines
            yield " \x08\x08\n";
            yield "\tWriting packages.json\r\n";
        })());
        $process->method('getExitCodeText')->willReturn('OK');

        $lines = [];
        foreach ($this->createRunner($process, self::COMMAND)->run() as $line) {
            $lines[] = $line;
            $this->assertFalse($this->lockFactory->createLock('build')->acquire(), 'The build holds the lock');
        }

        $this->assertSame(["'bin/satis' 'build'", 'Scanning packages', 'Writing packages.json', 'OK'], $lines);
        $this->assertTrue($this->lockFactory->createLock('build')->acquire(), 'The build releases the lock');
    }

    public function testOnBuildBuildsTheRepositoryAndSetsTheExitCode(): void
    {
        $process = $this->createMock(Process::class);
        $process->expects($this->once())->method('run')->willReturn(2);
        $command = [
            ...self::COMMAND,
            '--repository-url=git@github.com:acme/foo.git',
            '--repository-strict',
        ];
        $event = new BuildEvent(new Repository('git@github.com:acme/foo.git'));

        $this->createRunner($process, $command)->onBuild($event);

        $this->assertSame(2, $event->getStatus());
        $this->assertTrue($this->lockFactory->createLock('build')->acquire(), 'The build releases the lock');
    }

    public function testOnBuildWithProcessErrorSetsStatusOne(): void
    {
        $process = $this->createStub(Process::class);
        $process->method('run')->willThrowException(new RuntimeException('Unable to launch a new process.'));
        $event = new BuildEvent();

        $this->createRunner($process, self::COMMAND)->onBuild($event);

        $this->assertSame(1, $event->getStatus());
        $this->assertTrue($this->lockFactory->createLock('build')->acquire(), 'The build releases the lock');
    }

    /**
     * @param string[] $command The command the runner must create the process with
     */
    private function createRunner(Process $process, array $command): SatisBuildRunner
    {
        $processFactory = $this->createMock(ProcessFactory::class);
        $processFactory
            ->expects($this->once())
            ->method('create')
            ->with($command, 600)
            ->willReturn($process);

        return new SatisBuildRunner('satis.json', $this->lockFactory, $processFactory);
    }
}

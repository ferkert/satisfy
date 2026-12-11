<?php

namespace Playbloom\Runner;

use Playbloom\Event\BuildEvent;
use Playbloom\Model\Configuration;
use Playbloom\Process\ProcessFactory;
use Symfony\Component\Lock\LockFactory;
use Symfony\Component\Lock\LockInterface;
use Symfony\Component\Process\Exception\RuntimeException;

class SatisBuildRunner
{
    protected int $timeout = 600;

    protected LockInterface $lock;

    public function __construct(
        protected string $satisFilename,
        LockFactory $buildLockFactory,
        protected ProcessFactory $processFactory,
    ) {
        $this->lock = $buildLockFactory->createLock('build');
    }

    public function setProcessFactory(ProcessFactory $processFactory): self
    {
        $this->processFactory = $processFactory;

        return $this;
    }

    public function run(): \Generator
    {
        $this->lock->acquire(true);
        try {
            $process = $this->processFactory->create($this->getCommandLine(), $this->timeout);
            $process->start();

            yield $process->getCommandLine();

            foreach ($process as $line) {
                $line = $this->trimLine($line);
                if (empty($line)) {
                    continue;
                }
                yield $line;
            }

            yield $process->getExitCodeText();
        } finally {
            $this->lock->release();
        }
    }

    public function onBuild(BuildEvent $event): void
    {
        $command = $this->getCommandLine($event->getRepository()?->getUrl());
        $process = $this->processFactory->create($command, $this->timeout);

        try {
            $this->lock->acquire(true);
            $status = $process->run();
        } catch (RuntimeException) {
            $status = 1;
        } finally {
            $this->lock->release();
        }

        $event->setStatus($status);
    }

    /**
     * @return string[]
     */
    protected function getCommandLine(?string $repositoryUrl = null): array
    {
        $command = ['bin/satis', 'build'];
        // relative to the project root, the working directory of the build process
        $command[] = $this->satisFilename;
        $command[] = Configuration::OUTPUT_DIR;
        $command[] = '--skip-errors';
        $command[] = '--no-ansi';
        $command[] = '--verbose';
        if (!empty($repositoryUrl)) {
            $command[] = sprintf('--repository-url=%s', $repositoryUrl);
            // keep it while satis fails to build with one repo dependencies
            // https://github.com/composer/satis/issues/493
            $command[] = '--repository-strict';
        }

        return $command;
    }

    protected function trimLine(string $line): string
    {
        return trim($line, " \t\n\r\0\x0B\x08");
    }
}

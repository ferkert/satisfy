<?php

declare(strict_types=1);

namespace Ferkert\Tests\Process;

use Ferkert\Process\ProcessFactory;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Process\Process;

class ProcessFactoryTest extends TestCase
{
    public function testCreatesTheProcessInTheRootPath(): void
    {
        $factory = new ProcessFactory('/srv/satisfy', '/srv/composer');

        $process = $factory->create(['bin/satis', 'build', 'satis.json'], 60);

        $this->assertSame('/srv/satisfy', $factory->getRootPath());
        // the executable is relative to the root path, its arguments are not changed
        $this->assertSame(
            new Process(['/srv/satisfy/bin/satis', 'build', 'satis.json'])->getCommandLine(),
            $process->getCommandLine(),
        );
        $this->assertSame('/srv/satisfy', $process->getWorkingDirectory());
        $this->assertSame(60.0, $process->getTimeout());
    }

    public function testProcessGetsTheComposerHomeAndNoInteraction(): void
    {
        $process = new ProcessFactory('/srv/satisfy', '/srv/composer')->create(['bin/satis']);

        $this->assertSame(
            ['COMPOSER_HOME' => '/srv/composer', 'COMPOSER_NO_INTERACTION' => '1'],
            $process->getEnv(),
        );
        $this->assertNull($process->getTimeout());
    }
}

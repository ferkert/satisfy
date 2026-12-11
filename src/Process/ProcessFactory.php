<?php

declare(strict_types=1);

namespace Playbloom\Process;

use PHPMD\Attribute\SuppressWarnings;
use PHPMD\Rule\Controversial\Superglobals;
use Symfony\Component\Process\Process;

class ProcessFactory
{
    public function __construct(protected string $rootPath, protected string $composerHome)
    {
    }

    public function getRootPath(): string
    {
        return $this->rootPath;
    }

    public function create(array $command, ?int $timeout = null): Process
    {
        $exec = reset($command);
        $command[key($command)] = $this->rootPath . '/' . $exec;

        return new Process($command, $this->rootPath, $this->getEnv(), null, $timeout);
    }

    /**
     * The environment of the current process, including the variables from the .env files.
     */
    #[SuppressWarnings(Superglobals::class)]
    protected function getEnv(): array
    {
        $env = [];

        foreach ($_SERVER as $k => $v) {
            if (!is_string($v)) {
                continue;
            }
            $v = getenv($k);
            if (false !== $v) {
                $env[$k] = $v;
            }
        }

        foreach ($_ENV as $k => $v) {
            if (is_string($v)) {
                $env[$k] = $v;
            }
        }

        if (empty($env['COMPOSER_HOME'])) {
            $env['COMPOSER_HOME'] = $this->composerHome;
        }
        $env['COMPOSER_NO_INTERACTION'] = 1;

        return $env;
    }
}

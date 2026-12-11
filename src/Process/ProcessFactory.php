<?php

declare(strict_types=1);

namespace Ferkert\Process;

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

    /**
     * @param string[] $command The executable, relative to the root path, and its arguments
     */
    public function create(array $command, ?int $timeout = null): Process
    {
        $exec = reset($command);
        $command[key($command)] = $this->rootPath . '/' . $exec;

        return new Process($command, $this->rootPath, $this->getEnv(), null, $timeout);
    }

    /**
     * The variables that the process gets in addition to the environment of the current process.
     * Symfony Process passes that environment on, including the variables from the .env files.
     * The composer home is the resolved COMPOSER_HOME variable (see config/services.yaml).
     *
     * @return array<string, string>
     */
    protected function getEnv(): array
    {
        return [
            'COMPOSER_HOME' => $this->composerHome,
            'COMPOSER_NO_INTERACTION' => '1',
        ];
    }
}

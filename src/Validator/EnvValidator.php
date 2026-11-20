<?php

namespace Playbloom\Validator;

use Playbloom\Model\Configuration;
use Symfony\Component\Filesystem\Filesystem;

class EnvValidator
{
    private string $basePath;

    private string $satisFilename;

    private string $composerHome;

    public function __construct(string $root, string $satisFilename, string $composerHome)
    {
        $this->basePath = $root;
        $this->satisFilename = $satisFilename;
        $this->composerHome = $composerHome;
    }

    public function validate(): void
    {
        $filesystem = new Filesystem();
        // builds from before var/repository: the web server serves them without a login
        if (file_exists($this->basePath . DIRECTORY_SEPARATOR . 'public' . DIRECTORY_SEPARATOR . 'packages.json')) {
            throw new \RuntimeException('Old build files in public/ (packages.json, index.html, p2/, include/, archives) are publicly reachable without login and must be deleted');
        }
        if (!is_file($this->satisFilename)) {
            throw new \RuntimeException('Missing satis configuration file');
        }
        if (!is_writable($this->satisFilename)) {
            throw new \RuntimeException('Satis configuration file is read-only');
        }

        // a missing output directory is fine, Satis creates it on the first build
        $outputDir = $this->basePath . DIRECTORY_SEPARATOR . Configuration::OUTPUT_DIR;
        if (file_exists($outputDir) && !is_writable($outputDir)) {
            throw new \RuntimeException('Output directory ' . Configuration::OUTPUT_DIR . ' is read-only');
        }
        $composerHome = $this->composerHome;
        if (!$filesystem->isAbsolutePath($composerHome)) {
            $composerHome = $this->basePath . DIRECTORY_SEPARATOR . $composerHome;
        }
        if (!is_dir($composerHome)) {
            throw new \RuntimeException('Missing composer home directory');
        }
        if (!is_writable($composerHome)) {
            throw new \RuntimeException('Composer home directory is read-only');
        }
    }
}

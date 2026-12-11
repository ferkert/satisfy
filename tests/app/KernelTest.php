<?php

namespace Ferkert\Tests\app;

use Ferkert\Kernel;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Filesystem\Filesystem;

/**
 * Builds the container in a cache directory of its own: the other tests use the cached container
 * of the test environment and do not load the configuration again.
 */
class KernelTest extends TestCase
{
    private string $dir;

    protected function setUp(): void
    {
        $this->dir = sys_get_temp_dir() . '/satisfy-kernel-' . bin2hex(random_bytes(6));
    }

    protected function tearDown(): void
    {
        new Filesystem()->remove($this->dir);
    }

    public function testServicesOfTheEnvironmentTakePrecedence(): void
    {
        $kernel = new class('test', false, $this->dir) extends Kernel {
            public function __construct(string $environment, bool $debug, private readonly string $dir)
            {
                parent::__construct($environment, $debug);
            }

            public function getCacheDir(): string
            {
                return $this->dir . '/cache';
            }

            public function getBuildDir(): string
            {
                return $this->dir . '/build';
            }

            public function getLogDir(): string
            {
                return $this->dir . '/log';
            }
        };
        $kernel->boot();

        try {
            $container = $kernel->getContainer();
            // config/services.yaml
            $this->assertSame('git', $container->getParameter('github.auto_add_repo_type'));
            // config/services_test.yaml overrides services.yaml and config/parameters.yml
            $this->assertSame('stderr', $container->getParameter('log.handler'));
            $this->assertSame('vfs://root/satis.json', $container->getParameter('satis_filename'));
            // config/packages/*.yaml
            $this->assertContains('form/theme.html.twig', $container->getParameter('twig.form.resources'));
        } finally {
            $kernel->shutdown();
        }
    }
}

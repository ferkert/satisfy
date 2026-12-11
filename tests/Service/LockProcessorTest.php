<?php

namespace Ferkert\Tests\Service;

use Ferkert\Model\Repository;
use Ferkert\Service\LockProcessor;
use Ferkert\Service\Manager;
use PHPUnit\Framework\TestCase;

class LockProcessorTest extends TestCase
{
    private ?string $file = null;

    protected function tearDown(): void
    {
        if (null !== $this->file) {
            unlink($this->file);
        }
    }

    public function testAddsTheSourcesOfThePackagesAndTheDevPackages(): void
    {
        $added = null;
        $manager = $this->createMock(Manager::class);
        $manager
            ->expects($this->once())
            ->method('addAll')
            ->willReturnCallback(static function (array $repositories) use (&$added): void {
                $added = $repositories;
            });

        new LockProcessor($manager)->processFile($this->createLockFile([
            'packages' => [
                ['name' => 'acme/foo', 'source' => ['type' => 'git', 'url' => 'https://github.com/acme/foo.git']],
                // installed from its dist only
                ['name' => 'acme/dist', 'dist' => ['type' => 'zip', 'url' => 'https://example.com/dist.zip']],
                ['name' => 'acme/no-url', 'source' => ['type' => 'git', 'url' => '']],
                ['name' => 'acme/no-type', 'source' => ['url' => 'https://github.com/acme/no-type.git']],
            ],
            'packages-dev' => [
                ['name' => 'acme/bar', 'source' => ['type' => 'hg', 'url' => 'https://example.com/bar']],
            ],
        ]));

        $this->assertIsArray($added);
        $this->assertSame(
            [['https://github.com/acme/foo.git', 'git'], ['https://example.com/bar', 'hg']],
            array_map(
                static fn (Repository $repository): array => [$repository->getUrl(), $repository->getType()],
                $added,
            ),
        );
    }

    public function testLockFileWithoutPackagesAddsNothing(): void
    {
        $manager = $this->createMock(Manager::class);
        $manager->expects($this->once())->method('addAll')->with([]);

        new LockProcessor($manager)->processFile($this->createLockFile(['packages' => [], 'packages-dev' => []]));
    }

    /**
     * @param mixed[] $content
     */
    private function createLockFile(array $content): \SplFileObject
    {
        $this->file = (string) tempnam(sys_get_temp_dir(), 'composer-lock');
        file_put_contents($this->file, json_encode($content, JSON_THROW_ON_ERROR));

        return new \SplFileObject($this->file);
    }
}

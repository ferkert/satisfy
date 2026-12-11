<?php

namespace Ferkert\Tests\Command;

use Ferkert\Command\RebuildCommand;
use Ferkert\Tests\Traits\ComposerErrorHandlerTrait;
use org\bovigo\vfs\vfsStream;
use org\bovigo\vfs\vfsStreamDirectory;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;

class RebuildCommandTest extends TestCase
{
    use ComposerErrorHandlerTrait;

    private const string PACKAGES = 'vfs://root/var/repository/packages.json';

    private vfsStreamDirectory $root;

    protected function setUp(): void
    {
        $this->root = vfsStream::setup('root', null, [
            'satis.json' => (string) file_get_contents(__DIR__ . '/../fixtures/satis-minimal.json'),
        ]);
    }

    protected function tearDown(): void
    {
        $this->restoreComposerErrorHandlers();
    }

    public function testBuildsIntoTheOutputDirectoryOfTheProject(): void
    {
        $tester = $this->createTester();

        $this->assertSame(Command::SUCCESS, $tester->execute([]), $tester->getDisplay());

        $this->assertFileExists(self::PACKAGES);
        $this->assertFileExists('vfs://root/var/repository/index.html');
    }

    public function testSkipsTheBuildWithinTheLifetimeOfUnchangedConfiguration(): void
    {
        $this->setModificationTimes(time() - 60, time() - 30);
        $tester = $this->createTester();

        $this->assertSame(Command::SUCCESS, $tester->execute(['--lifetime' => 3600]));

        $this->assertSame('', $tester->getDisplay());
        $this->assertStringEqualsFile(self::PACKAGES, '{}');
    }

    #[DataProvider('outdatedBuilds')]
    public function testRebuildsOutdatedBuild(int $configModified, int $built): void
    {
        $this->setModificationTimes($configModified, $built);
        $tester = $this->createTester();

        $this->assertSame(Command::SUCCESS, $tester->execute(['--lifetime' => 3600]), $tester->getDisplay());

        $this->assertNotSame('{}', file_get_contents(self::PACKAGES));
    }

    /**
     * @return array<string, array{int, int}>
     */
    public static function outdatedBuilds(): array
    {
        return [
            'configuration changed after the build' => [time() - 30, time() - 60],
            'lifetime of the build expired' => [time() - 7200, time() - 7000],
        ];
    }

    private function setModificationTimes(int $configModified, int $built): void
    {
        vfsStream::create(['var' => ['repository' => ['packages.json' => '{}']]], $this->root);
        $this->root->getChild('satis.json')->lastModified($configModified);
        $this->root->getChild('var/repository/packages.json')->lastModified($built);
    }

    private function createTester(): CommandTester
    {
        return new CommandTester(new RebuildCommand($this->root->url() . '/satis.json', $this->root->url()));
    }
}

<?php

namespace Ferkert\Tests\Persister;

use Ferkert\Model\Configuration;
use Ferkert\Persister\JsonPersister;
use Ferkert\Persister\PersisterInterface;
use Ferkert\Tests\Traits\VfsTrait;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Serializer\SerializerInterface;

/**
 * Loads and saves satis.json with the serializer of the application.
 */
class JsonPersisterTest extends KernelTestCase
{
    use VfsTrait;

    protected function setUp(): void
    {
        parent::setUp();
        $this->vfsSetup();
    }

    protected function tearDown(): void
    {
        $this->vfsTearDown();
        parent::tearDown();
    }

    /**
     * Every option survives; missing options get their defaults and output-dir is replaced.
     */
    public function testSavesTheOptionsItLoads(): void
    {
        file_put_contents('vfs://root/satis.json', file_get_contents(__DIR__ . '/../fixtures/satis-full.json'));

        /** @var JsonPersister $persister */
        $persister = self::getContainer()->get(JsonPersister::class);
        $persister->flush($persister->load());

        $saved = json_decode(file_get_contents('vfs://root/satis.json'), true);
        $this->assertEquals([
            'name' => 'Test',
            'description' => 'Test repository',
            'homepage' => 'http://test.com',
            'output-dir' => 'var/repository',
            'output-html' => true,
            'require-all' => true,
            'require-dependencies' => true,
            'require-dev-dependencies' => false,
            'require-dependency-filter' => true,
            'repositories' => [
                [
                    'id' => '3a7ae01efd8ab3299ce8458bfced50d7',
                    'type' => 'git',
                    'url' => 'git@github.com:ludofleury/satisfy.git',
                    'installation-source' => 'dist',
                ],
            ],
            'require' => ['ludofleury/satisfy' => '*'],
            'archive' => [
                'directory' => 'dist',
                'format' => 'zip',
                'skip-dev' => false,
                'whitelist' => [],
                'blacklist' => [],
                'prefix-url' => 'http://test.com',
                'checksum' => true,
                'ignore-filters' => false,
                'override-dist-type' => false,
                'rearchive' => true,
            ],
            'minimum-stability' => 'dev',
            'minimum-stability-per-package' => ['psr/log' => 'stable'],
            'providers' => true,
            'config' => ['process-timeout' => 600],
            'pretty-print' => true,
            'providers-history-size' => 1,
            'abandoned' => [
                'psr/log' => true,
                'psr/container' => 'psr/constainer2',
            ],
            'blacklist' => ['psr/log' => '0.x'],
            '_comment' => '',
        ], $saved);
    }

    /**
     * The package lists of the archive are lists of names, unlike the blacklist of the
     * package selection.
     */
    public function testSavesTheArchiveBlacklist(): void
    {
        file_put_contents('vfs://root/satis.json', json_encode([
            'name' => 'test/test',
            'homepage' => 'http://test.com',
            'archive' => [
                'directory' => 'dist',
                'whitelist' => ['acme/public'],
                'blacklist' => ['acme/private'],
            ],
            'blacklist' => ['acme/broken' => '1.0.0'],
        ]));

        /** @var JsonPersister $persister */
        $persister = self::getContainer()->get(JsonPersister::class);
        $persister->flush($persister->load());

        $saved = json_decode(file_get_contents('vfs://root/satis.json'), true);
        $this->assertSame(['acme/public'], $saved['archive']['whitelist']);
        $this->assertSame(['acme/private'], $saved['archive']['blacklist']);
        $this->assertSame(['acme/broken' => '1.0.0'], $saved['blacklist']);
    }

    /**
     * The options that are not in the form survive saving the form.
     */
    public function testSavesTheOptionsWithoutFormField(): void
    {
        file_put_contents('vfs://root/satis.json', json_encode([
            'name' => 'test/test',
            'homepage' => 'http://test.com',
            'strip-hosts' => ['/private'],
            'providers-history-size' => 3,
            '_comment' => 'kept',
        ]));

        /** @var JsonPersister $persister */
        $persister = self::getContainer()->get(JsonPersister::class);
        $persister->flush($persister->load());

        $saved = json_decode(file_get_contents('vfs://root/satis.json'), true);
        $this->assertSame(['/private'], $saved['strip-hosts']);
        $this->assertSame(3, $saved['providers-history-size']);
        $this->assertSame('kept', $saved['_comment']);
    }

    public function testLoadFailsForEmptyContent(): void
    {
        $filePersister = $this->createStub(PersisterInterface::class);
        $filePersister->method('load')->willReturn(" \n");
        $serializer = $this->createStub(SerializerInterface::class);
        $persister = new JsonPersister($filePersister, $serializer, Configuration::class);

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('Satis file is empty.');

        $persister->load();
    }
}

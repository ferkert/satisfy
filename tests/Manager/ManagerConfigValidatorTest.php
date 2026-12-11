<?php

namespace Ferkert\Tests\Manager;

use Ferkert\Model\Configuration;
use Ferkert\Persister\JsonPersister;
use Ferkert\Service\Manager;
use Ferkert\Tests\Traits\SchemaValidatorTrait;
use Ferkert\Tests\Traits\VfsTrait;
use org\bovigo\vfs\vfsStreamFile;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Prophecy\Argument;
use Prophecy\PhpUnit\ProphecyTrait;
use Symfony\Component\Lock\LockFactory;
use Symfony\Component\Lock\Store\FlockStore;

class ManagerConfigValidatorTest extends TestCase
{
    use SchemaValidatorTrait;
    use VfsTrait;
    use ProphecyTrait;

    /** @var vfsStreamFile */
    protected $config;

    protected function setUp(): void
    {
        $this->vfsSetup();
        $this->vfsRoot->addChild($this->config = new vfsStreamFile('satis.json'));
    }

    protected function tearDown(): void
    {
        $this->vfsTearDown();
    }

    #[DataProvider('configFileProvider')]
    public function testConfigIsMatchingSatisSchema(string $configFilename): void
    {
        $this->assertTrue(copy($configFilename, $this->config->url()));
        $persister = $this->prophesize(JsonPersister::class);
        $persister
            ->load()
            ->willReturn(new Configuration());
        $persister
            ->flush(Argument::type(Configuration::class))
            ->shouldBeCalled();

        $lockFactory = new LockFactory(new FlockStore());
        $manager = new Manager($lockFactory, $persister->reveal());
        $manager->addAll([]);

        $this->validateSchema(json_decode($this->config->getContent()), $this->getSatisSchema());
        $this->assertJsonFileEqualsJsonFile($configFilename, $this->config->url());
    }

    /**
     * @return list<array{string}>
     */
    public static function configFileProvider(): array
    {
        return [
            [__DIR__ . '/../fixtures/satis-minimal.json'],
            [__DIR__ . '/../fixtures/satis-full.json'],
        ];
    }
}

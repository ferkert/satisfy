<?php

namespace Ferkert\Tests\Persister;

use Ferkert\Exception\MissingConfigException;
use Ferkert\Model\Configuration;
use Ferkert\Model\PackageConstraint;
use Ferkert\Model\Repository;
use Ferkert\Persister\ConfigurationNormalizer;
use Ferkert\Persister\ConfigurationSectionNormalizer;
use Ferkert\Persister\FilePersister;
use Ferkert\Persister\JsonPersister;
use Ferkert\Tests\Traits\SchemaValidatorTrait;
use Ferkert\Tests\Traits\VfsTrait;
use org\bovigo\vfs\vfsStream;
use org\bovigo\vfs\vfsStreamFile;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Filesystem\Exception\IOException;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\PropertyInfo\Extractor\PhpDocExtractor;
use Symfony\Component\PropertyInfo\Extractor\ReflectionExtractor;
use Symfony\Component\PropertyInfo\PropertyInfoExtractor;
use Symfony\Component\Serializer\Encoder\JsonEncoder;
use Symfony\Component\Serializer\Mapping\Factory\ClassMetadataFactory;
use Symfony\Component\Serializer\Mapping\Loader\AttributeLoader;
use Symfony\Component\Serializer\NameConverter\CamelCaseToSnakeCaseNameConverter;
use Symfony\Component\Serializer\NameConverter\MetadataAwareNameConverter;
use Symfony\Component\Serializer\Normalizer\ObjectNormalizer;
use Symfony\Component\Serializer\Serializer;

class FilePersisterTest extends KernelTestCase
{
    use SchemaValidatorTrait;
    use VfsTrait;

    /** @var FilePersister|null */
    protected $persister;

    protected function setUp(): void
    {
        parent::setUp();
        $this->vfsSetup();
        $this->persister = new FilePersister(
            new Filesystem(),
            $this->vfsRoot->url() . '/satis.json',
            $this->vfsRoot->url()
        );
    }

    protected function tearDown(): void
    {
        $this->vfsTearDown();
        $this->persister = null;
        parent::tearDown();
    }

    public function testDumpMustTruncateFile(): void
    {
        $config = [
            'name' => 'test',
            'homepage' => 'http://localhost',
            'repositories' => [
                [
                    'type' => 'git',
                    'url' => 'https://github.com/ludofleury/satisfy.git',
                ],
            ],
            'require-all' => true,
        ];
        $content = json_encode($config);
        $this->persister->flush($content);
        /** @var vfsStreamFile $configFile */
        $configFile = $this->vfsRoot->getChild('satis.json');
        $this->assertStringEqualsFile($configFile->url(), $content);
        $this->assertEquals($content, $this->persister->load());

        $this->validateSchema(json_decode($configFile->getContent()), $this->getSatisSchema());

        $config['repositories'] = [];
        $content = json_encode($config);
        $this->persister->flush($content);
        $this->assertStringEqualsFile($configFile->url(), $content);
        $this->assertEquals($content, $this->persister->load());
    }

    public function testPersisterNormalization(): void
    {
        $file = new vfsStreamFile('satis.json');
        $file->setContent(file_get_contents(__DIR__ . '/../fixtures/satis-full.json'));
        $this->vfsRoot->addChild($file);

        self::bootKernel();

        $classMetadataFactory = new ClassMetadataFactory(new AttributeLoader());
        $serializer = new Serializer(
            [
                new ConfigurationSectionNormalizer(),
                new ConfigurationNormalizer(),
                new ObjectNormalizer(
                    classMetadataFactory: new ClassMetadataFactory(new AttributeLoader()),
                    nameConverter: new MetadataAwareNameConverter(
                        $classMetadataFactory,
                        new CamelCaseToSnakeCaseNameConverter()
                    ),
                    propertyTypeExtractor: new PropertyInfoExtractor(
                        [],
                        [new PhpDocExtractor(), new ReflectionExtractor()]
                    )
                ),
            ],
            [new JsonEncoder()]
        );
        $persister = new JsonPersister(
            $this->persister,
            $serializer,
            Configuration::class
        );
        $config = $persister->load();

        // validate config
        $require = $config->getPackageSelection()->getRequire();
        $this->assertIsArray($require);
        $this->assertCount(1, $require);

        $repositories = $config->getRepositories();
        $this->assertCount(1, $repositories);
        // the denormalizer keys the repositories by their ID
        $this->assertSame($repositories->current()->getId(), $repositories->key());
        $stability = $config->getPackageSelection()->getMinimumStabilityPerPackage();
        self::assertArrayHasKey(0, $stability);

        // append additional repo
        $repositories->append(new Repository('http://localhost'));
        $config->setRepositories($repositories);

        // change existing, append additional require
        $constraint = reset($require);
        $constraint->setConstraint('^2.0');
        $config->getPackageSelection()->setRequire([
            $constraint,
            new PackageConstraint('psr/log', '^1.0'),
        ]);

        // add required specific package stability
        $config->getPackageSelection()->addMinimumStabilityPerPackage('phpunit/phpunit', 'alpha');

        $persister->flush($config);

        $config = $persister->load();

        $require = $config->getPackageSelection()->getRequire();
        $this->assertIsArray($require);
        $this->assertCount(2, $require);

        $repositories = $config->getRepositories();
        $this->assertCount(2, $repositories);
        // the denormalizer keys the repositories by their ID
        $this->assertSame($repositories->current()->getId(), $repositories->key());
    }

    public function testLoadFailsForEmptyFile(): void
    {
        vfsStream::newFile('satis.json')->at($this->vfsRoot)->setContent(" \n");

        $this->expectException(MissingConfigException::class);
        $this->expectExceptionMessage('Satis file is empty');

        $this->persister->load();
    }

    /**
     * Symfony's error handler throws warnings as exceptions in debug mode, so does this test.
     */
    public function testLoadFailsForFileItCannotRead(): void
    {
        vfsStream::newFile('satis.json', 0000)->at($this->vfsRoot)->setContent('{}');
        set_error_handler(static function (int $level, string $message): never {
            throw new \ErrorException($message, 0, $level);
        });

        try {
            $this->persister->load();
            $this->fail('An unreadable file must not be loaded');
        } catch (\RuntimeException $exception) {
            $this->assertSame('Unable to load the data from "vfs://root/satis.json"', $exception->getMessage());
            $this->assertInstanceOf(\ErrorException::class, $exception->getPrevious());
        } finally {
            restore_error_handler();
        }
    }

    public function testFlushFailsForFileThatIsNotWritable(): void
    {
        vfsStream::newFile('satis.json', 0444)->at($this->vfsRoot)->setContent('{}');

        $this->assertFlushFails('File "vfs://root/satis.json" is not writable.');
        $this->assertStringEqualsFile('vfs://root/satis.json', '{}');
    }

    public function testFlushFailsForNewFileInDirectoryThatIsNotWritable(): void
    {
        $this->vfsRoot->chmod(0555);

        $this->assertFlushFails('Path "vfs://root" is not writable.');
        $this->assertFalse($this->vfsRoot->hasChild('satis.json'));
    }

    private function assertFlushFails(string $reason): void
    {
        try {
            $this->persister->flush('{"name": "test"}');
            $this->fail('The data must not be persisted');
        } catch (\RuntimeException $exception) {
            $this->assertSame('Unable to persist the data to "vfs://root/satis.json"', $exception->getMessage());
            $previous = $exception->getPrevious();
            $this->assertInstanceOf(IOException::class, $previous);
            $this->assertSame($reason, $previous->getMessage());
        }
    }
}

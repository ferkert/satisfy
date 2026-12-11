<?php

namespace Ferkert\Tests\Persister;

use Ferkert\Model\Repository;
use Ferkert\Persister\ConfigurationNormalizer;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Serializer\Normalizer\DenormalizerInterface;
use Symfony\Component\Serializer\SerializerInterface;

class ConfigurationNormalizerTest extends TestCase
{
    public function testNormalizesNothing(): void
    {
        $normalizer = new ConfigurationNormalizer();

        $this->assertFalse($normalizer->supportsNormalization([new Repository('https://example.com/foo.git')]));
        $this->assertSame(['name' => 'test'], $normalizer->normalize(['name' => 'test']));
    }

    public function testDenormalizesTheRepositoriesOfTheConfigurationAsIterator(): void
    {
        $normalizer = new ConfigurationNormalizer();
        $data = [
            ['type' => 'git', 'url' => 'https://example.com/foo.git'],
            ['type' => 'vcs', 'url' => 'https://example.com/bar.git', 'installation-source' => 'source'],
        ];

        $context = ['deserialization_path' => 'repositories'];
        $this->assertTrue($normalizer->supportsDenormalization($data, \ArrayIterator::class, null, $context));
        $repositories = $normalizer->denormalize($data, \ArrayIterator::class);

        $this->assertSame(
            [
                md5('https://example.com/foo.git') => ['https://example.com/foo.git', 'git', 'dist'],
                md5('https://example.com/bar.git') => ['https://example.com/bar.git', 'vcs', 'source'],
            ],
            array_map(
                static fn (Repository $repository): array => [
                    $repository->getUrl(),
                    $repository->getType(),
                    $repository->getInstallationSource(),
                ],
                $repositories->getArrayCopy(),
            ),
        );
    }

    public function testOtherIteratorsAndTypesAreNotSupported(): void
    {
        $normalizer = new ConfigurationNormalizer();

        $context = ['deserialization_path' => 'require'];
        $this->assertFalse($normalizer->supportsDenormalization([], \ArrayIterator::class, null, $context));
        $this->assertFalse($normalizer->supportsDenormalization([], \ArrayIterator::class));
        $this->assertFalse($normalizer->supportsDenormalization([], Repository::class));
    }

    public function testDenormalizesOtherTypesWithTheSerializer(): void
    {
        $data = ['url' => 'https://example.com/foo.git'];
        $context = ['groups' => 'test'];
        $serializer = $this->createMockForIntersectionOfInterfaces([
            SerializerInterface::class,
            DenormalizerInterface::class,
        ]);
        $serializer
            ->expects($this->once())
            ->method('denormalize')
            ->with($data, Repository::class, 'json', $context)
            ->willReturn($repository = new Repository('https://example.com/foo.git'));
        $normalizer = new ConfigurationNormalizer();
        $normalizer->setSerializer($serializer);

        $this->assertSame($repository, $normalizer->denormalize($data, Repository::class, 'json', $context));
    }

    #[DataProvider('otherTypes')]
    public function testDenormalizesOtherTypesAsTheyAreWithoutSerializer(string $type): void
    {
        $this->assertSame(['name' => 'test'], new ConfigurationNormalizer()->denormalize(['name' => 'test'], $type));
    }

    /**
     * @return array<string, array{string}>
     */
    public static function otherTypes(): array
    {
        return [
            'class' => [Repository::class],
            'built-in type' => ['array'],
        ];
    }

    public function testNormalizesMissingRepositoriesAsEmptyList(): void
    {
        $this->assertSame([], ConfigurationNormalizer::normalizeRepositories(null));
    }
}

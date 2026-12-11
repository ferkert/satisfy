<?php

namespace Ferkert\Tests\Model;

use Ferkert\Model\Archive;
use Ferkert\Model\Configuration;
use Ferkert\Model\OutputOptions;
use Ferkert\Model\Repository;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The setters of the models that normalize their values.
 */
class ModelTest extends TestCase
{
    public function testArchiveKeepsTheAbsoluteDirectory(): void
    {
        $archive = new Archive();
        $archive->setAbsoluteDirectory('/srv/dist');

        $this->assertSame('/srv/dist', $archive->getAbsoluteDirectory());
    }

    #[DataProvider('emptyConfigs')]
    public function testEmptyConfigIsNull(mixed $config): void
    {
        $configuration = new Configuration();
        $configuration->setConfig(['secure-http' => false]);
        $configuration->setConfig($config);

        $this->assertNull($configuration->getConfig());
    }

    /**
     * @return array<string, array{mixed}>
     */
    public static function emptyConfigs(): array
    {
        return [
            'null' => [null],
            'empty string' => [''],
            'empty array' => [[]],
        ];
    }

    public function testConfigAsJsonIsDecoded(): void
    {
        $configuration = new Configuration();
        $configuration->setConfig('{"secure-http": false}');

        $this->assertSame(['secure-http' => false], $configuration->getConfig());
    }

    public function testEmptyIncludeFilenameIsNull(): void
    {
        $options = new OutputOptions();
        $options->setIncludeFilename('include/all$%hash%.json');
        $this->assertSame('include/all$%hash%.json', $options->getIncludeFilename());

        $options->setIncludeFilename('');
        $this->assertNull($options->getIncludeFilename());
    }

    public function testNotifyBatch(): void
    {
        $options = new OutputOptions();
        $options->setNotifyBatch('https://example.com/notify');

        $this->assertSame('https://example.com/notify', $options->getNotifyBatch());
    }

    public function testRepositoryAsStringIsItsUrl(): void
    {
        $this->assertSame('git@github.com:acme/foo.git', (string) new Repository('git@github.com:acme/foo.git'));
    }
}

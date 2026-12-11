<?php

namespace Ferkert\Tests\Service;

use Composer\Package\CompletePackage;
use Ferkert\Service\PackageMetadata;
use org\bovigo\vfs\vfsStream;
use PHPUnit\Framework\TestCase;

class PackageMetadataTest extends TestCase
{
    public function testInvalidNameHasNoVersions(): void
    {
        $root = vfsStream::setup();

        $this->assertSame([], new PackageMetadata($root->url())->getVersions('acme/../../.env'));
    }

    public function testBranchesComposerCannotOrderAreSortedByName(): void
    {
        $branches = [
            ['name' => 'acme/foo', 'version' => 'dev-feature-b'],
            ['name' => 'acme/foo', 'version' => 'dev-Feature-a'],
            ['name' => 'acme/foo', 'version' => 'dev-feature-10'],
            ['name' => 'acme/foo', 'version' => 'dev-feature-9'],
        ];
        $root = vfsStream::setup('root', null, [
            'var' => ['repository' => ['p2' => ['acme' => [
                'foo~dev.json' => json_encode(['packages' => ['acme/foo' => $branches]], JSON_THROW_ON_ERROR),
            ]]]],
        ]);

        $versions = new PackageMetadata($root->url())->getVersions('acme/foo');

        $this->assertSame(
            ['dev-feature-9', 'dev-feature-10', 'dev-Feature-a', 'dev-feature-b'],
            array_map(static fn (CompletePackage $version): string => $version->getPrettyVersion(), $versions),
        );
    }
}

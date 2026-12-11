<?php

namespace Ferkert\Tests\Validator;

use Ferkert\Validator\EnvValidator;
use org\bovigo\vfs\vfsStream;
use PHPUnit\Framework\TestCase;

class EnvValidatorTest extends TestCase
{
    public function testRelativeComposerHomeIsResolvedAgainstProjectRoot(): void
    {
        // without var/repository: Satis creates the output directory on the first build
        $root = vfsStream::setup('root', null, [
            'satis.json' => '{}',
            'var' => ['composer' => []],
        ]);

        $validator = new EnvValidator($root->url(), $root->url() . '/satis.json', 'var/composer');

        $this->expectNotToPerformAssertions();
        $validator->validate();
    }

    public function testMissingComposerHomeIsReported(): void
    {
        $root = vfsStream::setup('root', null, ['satis.json' => '{}']);

        $validator = new EnvValidator($root->url(), $root->url() . '/satis.json', 'var/composer');

        $this->expectExceptionMessage('Missing composer home directory');
        $validator->validate();
    }

    public function testOldBuildInTheDocumentRootIsReported(): void
    {
        $root = vfsStream::setup('root', null, [
            'public' => ['packages.json' => '{}'],
            'satis.json' => '{}',
            'var' => ['composer' => []],
        ]);

        $validator = new EnvValidator($root->url(), $root->url() . '/satis.json', 'var/composer');

        $this->expectExceptionMessage('Old build files in public/');
        $validator->validate();
    }

    public function testReadOnlyConfigurationIsReported(): void
    {
        $root = vfsStream::setup('root', null, ['var' => ['composer' => []]]);
        vfsStream::newFile('satis.json', 0444)->at($root)->setContent('{}');

        $validator = new EnvValidator($root->url(), $root->url() . '/satis.json', 'var/composer');

        $this->expectExceptionMessage('Satis configuration file is read-only');
        $validator->validate();
    }

    public function testReadOnlyOutputDirectoryIsReported(): void
    {
        $root = vfsStream::setup('root', null, ['satis.json' => '{}', 'var' => ['composer' => [], 'repository' => []]]);
        $root->getChild('var/repository')->chmod(0555);

        $validator = new EnvValidator($root->url(), $root->url() . '/satis.json', 'var/composer');

        $this->expectExceptionMessage('Output directory var/repository is read-only');
        $validator->validate();
    }

    public function testReadOnlyComposerHomeIsReported(): void
    {
        $root = vfsStream::setup('root', null, ['satis.json' => '{}', 'composer' => []]);
        $root->getChild('composer')->chmod(0555);

        // an absolute path is not resolved against the project root
        $validator = new EnvValidator('/srv/satisfy', $root->url() . '/satis.json', $root->url() . '/composer');

        $this->expectExceptionMessage('Composer home directory is read-only');
        $validator->validate();
    }
}

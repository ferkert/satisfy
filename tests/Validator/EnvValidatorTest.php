<?php

namespace Playbloom\Tests\Validator;

use org\bovigo\vfs\vfsStream;
use PHPUnit\Framework\TestCase;
use Playbloom\Validator\EnvValidator;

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
}

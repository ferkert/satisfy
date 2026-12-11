<?php

namespace Ferkert\Tests\Validator\Constraints;

use Ferkert\Validator\Constraints\ComposerLock;
use Ferkert\Validator\Constraints\ComposerLockValidator;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\Validator\Constraint;
use Symfony\Component\Validator\Exception\InvalidArgumentException;
use Symfony\Component\Validator\Test\ConstraintValidatorTestCase;

/**
 * @extends ConstraintValidatorTestCase<ComposerLockValidator>
 */
class ComposerLockValidatorTest extends ConstraintValidatorTestCase
{
    private ?string $file = null;

    protected function tearDown(): void
    {
        if (null !== $this->file) {
            unlink($this->file);
        }
        parent::tearDown();
    }

    protected function createValidator(): ComposerLockValidator
    {
        return new ComposerLockValidator();
    }

    public function testConstraintIsOnProperties(): void
    {
        $this->assertSame(Constraint::PROPERTY_CONSTRAINT, new ComposerLock()->getTargets());
        $this->assertFileExists(new ComposerLock()->getSchemaPath());
    }

    public function testNullIsValid(): void
    {
        $this->validator->validate(null, new ComposerLock());

        $this->assertNoViolation();
    }

    public function testValueThatIsNoUploadedFileIsRejected(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('This validator expects a UploadedFile, given "string"');

        $this->validator->validate('composer.lock', new ComposerLock());
    }

    public function testValidLockFile(): void
    {
        $this->validator->validate($this->upload([
            'packages' => [
                [
                    'name' => 'acme/foo',
                    'source' => ['type' => 'git', 'url' => 'https://github.com/acme/foo.git', 'reference' => 'abc'],
                ],
            ],
        ]), new ComposerLock());

        $this->assertNoViolation();
    }

    public function testInvalidLockFileGetsAViolationPerError(): void
    {
        $this->validator->validate($this->upload([
            'packages' => [
                ['name' => 'acme/foo', 'source' => ['type' => 'git', 'reference' => 'abc']],
            ],
        ]), new ComposerLock());

        $messages = [];
        foreach ($this->context->getViolations() as $violation) {
            $messages[] = $violation->getMessage();
        }
        $this->assertCount(2, $messages);
        $this->assertSame('Invalid composer.lock file given:', $messages[0]);
        $this->assertStringContainsString('url', $messages[1]);
        $this->assertStringContainsString('required', $messages[1]);
    }

    /**
     * @param mixed[] $content
     */
    private function upload(array $content): UploadedFile
    {
        $this->file = (string) tempnam(sys_get_temp_dir(), 'composer-lock');
        file_put_contents($this->file, json_encode($content, JSON_THROW_ON_ERROR));

        return new UploadedFile($this->file, 'composer.lock', 'application/json', null, true);
    }
}

<?php

namespace Playbloom\Validator\Constraints;

use JsonSchema\Validator;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\Validator\Constraint;
use Symfony\Component\Validator\ConstraintValidator;
use Symfony\Component\Validator\Exception\InvalidArgumentException;

/**
 * Composer.lock validator
 *
 * @author Julius Beckmann <php@h4cc.de>
 */
class ComposerLockValidator extends ConstraintValidator
{
    /**
     * {@inheritdoc}
     */
    public function validate(mixed $data, Constraint $constraint): void
    {
        if (null === $data) {
            return;
        }
        if (!$data instanceof UploadedFile) {
            throw new InvalidArgumentException(
                sprintf('This validator expects a UploadedFile, given "%s"', get_debug_type($data)),
            );
        }

        $composerData = json_decode(file_get_contents($data->openFile()->getRealPath()));
        $schema = null;
        if ($constraint instanceof ComposerLock) {
            $schema = $this->getSchema($constraint->getSchemaPath());
        }

        // In version 1.1.0 of the validator, "required" attributes are not used.
        // So data structure might be partially unset.
        $validator = new Validator();
        $validator->check($composerData, $schema);

        if (!$validator->isValid()) {
            $this->context->addViolation('Invalid composer.lock file given:');
        }

        foreach ($validator->getErrors() as $error) {
            $this->context->addViolation(sprintf("[%s] %s\n", $error['property'], $error['message']));
        }
    }

    /**
     * Returns schema data for validation.
     */
    private function getSchema(string $path): mixed
    {
        $schemaJson = file_get_contents($path);

        return json_decode($schemaJson);
    }
}

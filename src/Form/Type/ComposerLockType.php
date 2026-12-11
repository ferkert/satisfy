<?php

declare(strict_types=1);

namespace Ferkert\Form\Type;

use Ferkert\Validator\Constraints\ComposerLock;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\FileType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Composer.lock upload form type.
 *
 * @author Julius Beckmann <php@h4cc.de>
 *
 * @extends AbstractType<array<string, mixed>>
 */
class ComposerLockType extends AbstractType
{
    #[\Override]
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add(
                'file',
                FileType::class,
                [
                    'label' => false,
                    'constraints' => [
                        new Assert\NotBlank(),
                        new ComposerLock(),
                    ],
                ]
            );
    }
}

<?php

declare(strict_types=1);

namespace Ferkert\Form\Type;

use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\FormBuilderInterface;

/**
 * Class DeleteFormType
 *
 * @extends AbstractType<array<string, mixed>>
 */
class DeleteFormType extends AbstractType
{
    /**
     * {@inheritdoc}
     */
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder->setMethod('DELETE');
    }
}

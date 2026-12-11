<?php

declare(strict_types=1);

namespace Ferkert\Form\Type;

use Ferkert\Model\PackageConstraint;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * @extends AbstractType<PackageConstraint>
 */
class PackageConstraintType extends AbstractType
{
    #[\Override]
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add(
                'package',
                TextType::class,
                [
                    'required' => true,
                    'empty_data' => '',
                    'constraints' => [
                        new Assert\NotBlank(),
                    ],
                    'attr' => [
                        'placeholder' => 'Package name',
                    ],
                ]
            )
            ->add('constraint', TextType::class, [
                'required' => true,
                'empty_data' => '',
                'constraints' => [
                    new Assert\NotBlank(),
                ],
                'attr' => [
                    'placeholder' => 'Package version, i.e. ^1.0',
                ],
            ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => PackageConstraint::class,
            'empty_data' => static fn (): PackageConstraint => new PackageConstraint('', ''),
        ]);
    }

    public function getBlockPrefix(): string
    {
        return 'PackageConstraintType';
    }
}

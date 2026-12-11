<?php

declare(strict_types=1);

namespace Ferkert\Form\Type;

use Ferkert\Model\PackageSelection;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\CollectionType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * The options that select the packages of the repository and their versions.
 *
 * @extends AbstractType<PackageSelection>
 */
class PackageSelectionType extends AbstractType
{
    #[\Override]
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('require', CollectionType::class, [
                'required' => false,
                'allow_add' => true,
                'allow_delete' => true,
                'delete_empty' => true,
                'entry_type' => PackageConstraintType::class,
                'prototype' => true,
                'constraints' => [
                    new Assert\Valid(),
                ],
            ])
            ->add('blacklist', CollectionType::class, [
                'required' => false,
                'allow_add' => true,
                'allow_delete' => true,
                'delete_empty' => true,
                'entry_type' => PackageConstraintType::class,
                'prototype' => true,
                'help' => 'Package versions to exclude after the packages above have been selected.',
                'constraints' => [
                    new Assert\Valid(),
                ],
            ])
            ->add('abandoned', CollectionType::class, [
                'required' => false,
                'allow_add' => true,
                'allow_delete' => true,
                'delete_empty' => true,
                'entry_type' => AbandonedType::class,
                'prototype' => true,
                'help' => 'Packages to mark as abandoned, optionally with a replacement package.',
                'constraints' => [
                    new Assert\Valid(),
                ],
            ])
            ->add('requireAll', CheckboxType::class, [
                'required' => false,
                'help' => 'Select all versions of all packages in the configured repositories.',
            ])
            ->add('requireDependencies', CheckboxType::class, [
                'required' => false,
                'help' => 'Resolve all dependencies of the selected packages from the configured repositories.',
            ])
            ->add('requireDevDependencies', CheckboxType::class, [
                'required' => false,
            ])
            ->add('requireDependencyFilter', CheckboxType::class, [
                'required' => false,
            ])
            ->add('minimumStability', ChoiceType::class, [
                'required' => false,
                'choices' => PackageStabilityType::STABILITY_LEVELS,
                'constraints' => [
                    new Assert\Choice(choices: PackageStabilityType::STABILITY_LEVELS),
                ],
            ])
            ->add('minimumStabilityPerPackage', CollectionType::class, [
                'required' => false,
                'allow_add' => true,
                'allow_delete' => true,
                'delete_empty' => true,
                'entry_type' => PackageStabilityType::class,
                'prototype' => true,
                'constraints' => [
                    new Assert\Valid(),
                ],
            ]);
    }

    #[\Override]
    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => PackageSelection::class,
        ]);
    }
}

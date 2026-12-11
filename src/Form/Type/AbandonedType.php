<?php

declare(strict_types=1);

namespace Ferkert\Form\Type;

use Ferkert\Model\Abandoned;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * @extends AbstractType<Abandoned>
 */
class AbandonedType extends AbstractType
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
                        'placeholder' => 'Abandoned package name',
                    ],
                ]
            )
            ->add('replacement', TextType::class, [
                'required' => true,
                'empty_data' => '',
                'attr' => [
                    'placeholder' => 'Package name/URL pointing to a recommended alternative(can be empty)',
                ],
            ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => Abandoned::class,
            'empty_data' => static fn (): Abandoned => new Abandoned('', null),
        ]);
    }

    public function getBlockPrefix(): string
    {
        return 'AbandonedType';
    }
}

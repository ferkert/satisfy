<?php

namespace Ferkert\Form\Type;

use Ferkert\Form\DataTransformer\JsonTextTransformer;
use Ferkert\Model\Configuration;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\Extension\Core\Type\UrlType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * The form for satis.json. The options that select the packages and the options for the
 * output have their own form types, like in the model.
 *
 * @extends AbstractType<Configuration>
 */
class ConfigurationType extends AbstractType
{
    #[\Override]
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('name', TextType::class, [
                'required' => true,
                'constraints' => [
                    new Assert\NotBlank(),
                    new Assert\Regex('#[a-z0-9]([_.-]?[a-z0-9]+)*/[a-z0-9]([_.-]?[a-z0-9]+)*#'),
                ],
            ])
            ->add('description', TextareaType::class, [
                'required' => false,
            ])
            ->add('homepage', UrlType::class, [
                'required' => true,
                'constraints' => [
                    new Assert\NotBlank(),
                ],
            ])
            ->add('packageSelection', PackageSelectionType::class, [
                'label' => false,
            ])
            ->add('outputOptions', OutputOptionsType::class, [
                'label' => false,
            ])
            ->add('config', TextareaType::class, [
                'required' => false,
                'empty_data' => '',
                'trim' => true,
                'help' => 'Composer configuration options as JSON.',
                'attr' => [
                    'rows' => 6,
                    'class' => 'font-monospace',
                    'spellcheck' => 'false',
                ],
            ]);
        $builder->get('config')->addModelTransformer(new JsonTextTransformer());
    }
}

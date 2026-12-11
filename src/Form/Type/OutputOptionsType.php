<?php

declare(strict_types=1);

namespace Ferkert\Form\Type;

use Ferkert\Model\Configuration;
use Ferkert\Model\OutputOptions;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\Extension\Core\Type\UrlType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * The options for the files that Satis writes.
 *
 * @extends AbstractType<OutputOptions>
 */
class OutputOptionsType extends AbstractType
{
    #[\Override]
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('includeFilename', TextType::class, [
                'required' => false,
                'help' => 'Filename of the include file. Default: include/all${SHA1_HASH}.json',
            ])
            ->add('outputHtml', CheckboxType::class, [
                'required' => false,
                'label' => 'Output HTML',
                'help' => 'Build a static web page that lists all packages.',
            ])
            ->add('providers', CheckboxType::class, [
                'required' => false,
                'help' => 'Dump package providers.',
            ])
            ->add('twigTemplate', TextType::class, [
                'required' => false,
                'help' => 'Twig template for the generated index.html page. Satisfy\'s package page: '
                    . Configuration::DEFAULT_TWIG_TEMPLATE . '. Leave empty for the Satis default page.',
            ])
            ->add('notifyBatch', UrlType::class, [
                'label' => 'Notify batch URL',
                'required' => false,
                'help' => 'URL that is called every time a user installs a package.',
            ])
            ->add('prettyPrint', CheckboxType::class, [
                'label' => 'Pretty print',
                'required' => false,
                'help' => 'Write indented JSON files (JSON_PRETTY_PRINT).',
            ]);
    }

    #[\Override]
    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => OutputOptions::class,
        ]);
    }
}

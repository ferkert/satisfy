<?php

declare(strict_types=1);

namespace Ferkert\Form\Type;

use Ferkert\Security\User;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\PasswordType;
use Symfony\Component\Form\Extension\Core\Type\RepeatedType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Adds or edits a user account. Works with an array (username, plainPassword, admin), because
 * User is immutable: the controller builds the User from it.
 *
 * The username can only be set when adding a user, it is the login for Composer. When editing,
 * an empty password keeps the current one.
 *
 * @extends AbstractType<array<string, mixed>>
 */
class UserType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $isNew = $options['is_new'];

        if ($isNew) {
            $builder->add('username', TextType::class, [
                'label' => 'Username',
                'help' => 'Letters, digits, ".", "_" and "-". Used to sign in, also with Composer; '
                    . 'it cannot be changed later.',
                'attr' => ['autocomplete' => 'off', 'class' => 'font-monospace'],
                'constraints' => [
                    new Assert\NotBlank(),
                    new Assert\Regex(
                        pattern: User::USERNAME_PATTERN,
                        message: 'The username may only contain letters, digits, ".", "_" and "-".',
                    ),
                ],
            ]);
        }

        $passwordConstraints = [
            new Assert\Length(
                min: User::MIN_PASSWORD_LENGTH,
                minMessage: 'The password must have at least {{ limit }} characters.',
            ),
        ];
        if ($isNew) {
            array_unshift($passwordConstraints, new Assert\NotBlank());
        }

        $builder
            ->add('plainPassword', RepeatedType::class, [
                'type' => PasswordType::class,
                'required' => $isNew,
                'invalid_message' => 'The passwords do not match.',
                // keeps browsers from filling in the password of the signed-in admin
                'options' => ['attr' => ['autocomplete' => 'new-password']],
                'first_options' => [
                    'label' => $isNew ? 'Password' : 'New password',
                    'help' => $isNew
                        ? sprintf('At least %d characters.', User::MIN_PASSWORD_LENGTH)
                        : sprintf(
                            'At least %d characters. Leave empty to keep the current password.',
                            User::MIN_PASSWORD_LENGTH,
                        ),
                ],
                'second_options' => ['label' => 'Repeat the password'],
                'constraints' => $passwordConstraints,
            ])
            ->add('admin', CheckboxType::class, [
                'label' => 'Admin',
                'required' => false,
                'help' => 'Can manage the repositories, the configuration and the users under /admin.',
            ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'is_new' => false,
        ]);
        $resolver->setAllowedTypes('is_new', 'bool');
    }
}

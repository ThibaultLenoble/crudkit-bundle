<?php

declare(strict_types=1);

namespace Tlenoble\CoreBundle\Form\User;

use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\PasswordType;
use Symfony\Component\Form\Extension\Core\Type\RepeatedType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Security\Core\Validator\Constraints\UserPassword;
use Tlenoble\CoreBundle\User\UserManager;

/**
 * The current password is asked first: an open session alone cannot change it.
 *
 * @extends AbstractType<array{current: string, password: string}>
 */
final class ChangePasswordType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('current', PasswordType::class, [
                'label' => 'core.account.current_password',
                'constraints' => [new UserPassword(message: 'core.account.wrong_password')],
                'attr' => ['autocomplete' => 'current-password', 'maxlength' => 4096],
            ])
            ->add('password', RepeatedType::class, [
                'type' => PasswordType::class,
                'invalid_message' => 'core.password.mismatch',
                'first_options' => ['label' => 'core.password.new', 'attr' => ['autocomplete' => 'new-password', 'maxlength' => 4096]],
                'second_options' => ['label' => 'core.password.repeat', 'attr' => ['autocomplete' => 'new-password', 'maxlength' => 4096]],
                'constraints' => UserManager::passwordConstraints(),
            ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['translation_domain' => 'TlenobleCore']);
    }
}

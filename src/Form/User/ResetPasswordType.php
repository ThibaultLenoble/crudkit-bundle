<?php

declare(strict_types=1);

namespace Tlenoble\CoreBundle\Form\User;

use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\PasswordType;
use Symfony\Component\Form\Extension\Core\Type\RepeatedType;
use Symfony\Component\Form\FormBuilderInterface;
use Tlenoble\CoreBundle\User\UserManager;

/**
 * @extends AbstractType<array{password: string}>
 */
final class ResetPasswordType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder->add('password', RepeatedType::class, [
            'type' => PasswordType::class,
            'translation_domain' => 'TlenobleCore',
            'first_options' => ['label' => 'core.password.new', 'attr' => ['autocomplete' => 'new-password', 'maxlength' => 4096]],
            'second_options' => ['label' => 'core.password.repeat', 'attr' => ['autocomplete' => 'new-password', 'maxlength' => 4096]],
            'invalid_message' => 'core.password.mismatch',
            'empty_data' => '',
            'constraints' => UserManager::passwordConstraints(),
        ]);
    }
}

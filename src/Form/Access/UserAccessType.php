<?php

declare(strict_types=1);

namespace Tlenoble\CoreBundle\Form\Access;

use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * Roles and status of a user, the only things the security screens change on an account.
 *
 * @extends AbstractType<array{roles: list<string>, enabled: bool}>
 */
final class UserAccessType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $roles = \is_array($options['roles'] ?? null) ? array_values(array_filter($options['roles'], \is_string(...))) : [];
        $builder
            ->add('roles', ChoiceType::class, [
                'label' => 'core.security.user.roles',
                'choices' => array_combine($roles, $roles),
                'choice_translation_domain' => false,
                'multiple' => true,
                'expanded' => true,
                'required' => false,
            ])
            ->add('enabled', CheckboxType::class, ['label' => 'core.security.user.enabled', 'required' => false]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setRequired('roles');
        $resolver->setAllowedTypes('roles', 'string[]');
        $resolver->setDefaults(['translation_domain' => 'TlenobleCore']);
    }
}

<?php

declare(strict_types=1);

namespace Tlenoble\CoreBundle\Form\Access;

use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Tlenoble\CoreBundle\Entity\Access\Role;

/**
 * @extends AbstractType<Role>
 */
final class RoleType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $role = $options['data'] ?? null;
        $self = $role instanceof Role ? $role->getCode() : '';
        $roles = \is_array($options['roles'] ?? null) ? array_filter($options['roles'], \is_string(...)) : [];
        $parents = array_values(array_filter($roles, static fn (string $code): bool => $code !== $self));
        $builder
            // Users hold the code: it never changes once created
            ->add('code', TextType::class, [
                'label' => 'core.security.role.code',
                'empty_data' => '',
                'disabled' => true !== ($options['is_new'] ?? true),
                'attr' => ['placeholder' => 'ROLE_EDITOR'],
                'width' => 'half',
            ])
            ->add('label', TextType::class, ['label' => 'core.security.role.label', 'empty_data' => '', 'width' => 'half'])
            ->add('parents', ChoiceType::class, [
                'label' => 'core.security.role.parents',
                'choices' => array_combine($parents, $parents),
                'choice_translation_domain' => false,
                'multiple' => true,
                'expanded' => true,
                'required' => false,
            ]);

        // Permissions of the role, ticked in the same screen (unmapped: saved by the security manager)
        /** @var array<string, mixed> $permissionOptions checked by configureOptions() */
        $permissionOptions = \is_array($options['permission_options'] ?? null) ? $options['permission_options'] : [];
        if ([] !== $permissionOptions) {
            $builder->add('permissions', ChoiceType::class, [...$permissionOptions, 'data' => $options['granted'] ?? []]);
        }
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['data_class' => Role::class, 'is_new' => true, 'translation_domain' => 'TlenobleCore', 'permission_options' => [], 'granted' => []]);
        $resolver->setAllowedTypes('permission_options', 'array');
        $resolver->setAllowedTypes('granted', 'string[]');
        $resolver->setRequired('roles');
        $resolver->setAllowedTypes('is_new', 'bool');
        $resolver->setAllowedTypes('roles', 'string[]');
    }
}

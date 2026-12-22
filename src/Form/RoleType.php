<?php

declare(strict_types=1);

namespace Tlenoble\CoreBundle\Form;

use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Tlenoble\CoreBundle\Entity\Role;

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
            ])
            ->add('label', TextType::class, ['label' => 'core.security.role.label', 'empty_data' => ''])
            ->add('parents', ChoiceType::class, [
                'label' => 'core.security.role.parents',
                'choices' => array_combine($parents, $parents),
                'choice_translation_domain' => false,
                'multiple' => true,
                'expanded' => true,
                'required' => false,
            ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['data_class' => Role::class, 'is_new' => true, 'translation_domain' => 'TlenobleCore']);
        $resolver->setRequired('roles');
        $resolver->setAllowedTypes('is_new', 'bool');
        $resolver->setAllowedTypes('roles', 'string[]');
    }
}

<?php

declare(strict_types=1);

namespace CrudKit\Bundle\Form\Access;

use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\EmailType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Invitation of a new user: the address and the roles the inviter may give.
 *
 * @extends AbstractType<array{email: string, roles: list<string>}>
 */
final class InviteUserType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $roles = \is_array($options['roles'] ?? null) ? array_values(array_filter($options['roles'], \is_string(...))) : [];
        $builder
            ->add('email', EmailType::class, [
                'label' => 'core.security.user.email',
                'constraints' => [new Assert\NotBlank(), new Assert\Email(mode: Assert\Email::VALIDATION_MODE_STRICT), new Assert\Length(max: 180)],
            ])
            ->add('roles', ChoiceType::class, [
                'label' => 'core.security.user.roles',
                'choices' => array_combine($roles, $roles),
                'choice_translation_domain' => false,
                'multiple' => true,
                'expanded' => true,
                'required' => false,
            ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setRequired('roles');
        $resolver->setAllowedTypes('roles', 'string[]');
        $resolver->setDefaults(['translation_domain' => 'CrudKit']);
    }
}

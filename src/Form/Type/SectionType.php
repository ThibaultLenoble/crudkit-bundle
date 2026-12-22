<?php

declare(strict_types=1);

namespace Tlenoble\CoreBundle\Form\Type;

use Symfony\Component\Form\AbstractType;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * A card of a form: a title, an optional help text and its own fields on the 12-column grid.
 * Its fields edit the object of the form itself (inherit_data): only the layout changes.
 *
 *     $builder->add('general', SectionType::class, ['label' => 'General', 'width' => 'two_thirds']);
 *     $builder->get('general')
 *         ->add('name', TextType::class, ['width' => 'half'])
 *         ->add('category', EntityType::class, ['class' => Category::class, 'width' => 'half']);
 *
 * Sections sit side by side on wide screens through their "width" option.
 *
 * @extends AbstractType<mixed>
 */
final class SectionType extends AbstractType
{
    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'inherit_data' => true,
            'required' => false,
        ]);
    }

    public function getBlockPrefix(): string
    {
        return 'core_section';
    }
}

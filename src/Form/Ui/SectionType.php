<?php

declare(strict_types=1);

namespace CrudKit\Bundle\Form\Ui;

use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\Form\FormView;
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
 * Sections sit side by side on wide screens through their "width" option. For a main column and a
 * right column that stack their sections each on its own, put the right ones in "side":
 *
 *     $builder->add('publication', SectionType::class, ['label' => 'Publication', 'column' => 'side']);
 *
 * The main column takes 8 of the 12 columns and the side one 4; on a narrow screen the side
 * column comes under the main one.
 *
 * @extends AbstractType<mixed>
 */
final class SectionType extends AbstractType
{
    public const array COLUMNS = ['main', 'side'];

    public function buildView(FormView $view, FormInterface $form, array $options): void
    {
        $view->vars['column'] = $options['column'] ?? 'main';
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'inherit_data' => true,
            'required' => false,
            'column' => 'main',
        ]);
        $resolver->setAllowedValues('column', self::COLUMNS);
    }

    public function getBlockPrefix(): string
    {
        return 'core_section';
    }
}

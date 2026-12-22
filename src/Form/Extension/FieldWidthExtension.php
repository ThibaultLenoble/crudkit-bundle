<?php

declare(strict_types=1);

namespace Tlenoble\CoreBundle\Form\Extension;

use Symfony\Component\Form\AbstractTypeExtension;
use Symfony\Component\Form\Extension\Core\Type\FormType;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\Form\FormView;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * "width" option of every field: its share of the 12 columns of the form on wide screens.
 *
 *     ->add('price', MoneyType::class, ['width' => 'half'])
 *
 * Fields take the full width by default and always on small screens.
 */
final class FieldWidthExtension extends AbstractTypeExtension
{
    public const array WIDTHS = ['full', 'two_thirds', 'half', 'third', 'quarter'];

    public static function getExtendedTypes(): iterable
    {
        return [FormType::class];
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefault('width', 'full');
        $resolver->setAllowedValues('width', self::WIDTHS);
    }

    public function buildView(FormView $view, FormInterface $form, array $options): void
    {
        $view->vars['width'] = $options['width'] ?? 'full';
    }
}

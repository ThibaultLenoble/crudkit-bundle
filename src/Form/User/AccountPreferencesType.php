<?php

declare(strict_types=1);

namespace Tlenoble\CoreBundle\Form\User;

use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Intl\Locales;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * @extends AbstractType<array{locale: ?string}>
 */
final class AccountPreferencesType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $choices = [];
        foreach (\is_array($options['locales'] ?? null) ? $options['locales'] : [] as $locale) {
            if (\is_string($locale)) {
                // Each language in its own name: "Français", "English"
                $choices[ucfirst(Locales::getName($locale, $locale))] = $locale;
            }
        }

        $builder->add('locale', ChoiceType::class, [
            'label' => 'core.account.language',
            'choices' => $choices,
            'choice_translation_domain' => false,
            'placeholder' => 'core.account.language_auto',
            'required' => false,
        ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setRequired('locales');
        $resolver->setAllowedTypes('locales', 'string[]');
        $resolver->setDefaults(['translation_domain' => 'TlenobleCore']);
    }
}

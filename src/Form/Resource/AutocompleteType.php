<?php

declare(strict_types=1);

namespace Tlenoble\CoreBundle\Form\Resource;

use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\CallbackTransformer;
use Symfony\Component\Form\Exception\TransformationFailedException;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Form\FormEvent;
use Symfony\Component\Form\FormEvents;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\Form\FormView;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Tlenoble\CoreBundle\Resource\Autocompleter;
use Tlenoble\CoreBundle\Resource\ResourceDefinition;
use Tlenoble\CoreBundle\Resource\ResourceRegistry;

/**
 * A to-one association found by its label as one types, from the same endpoint as the filter
 * of the list. The association must be searchable: #[Autocomplete(label: 'name')] or
 * #[Filter(path: 'name')] on the property.
 *
 *     ->add('category', AutocompleteType::class)
 *
 * The resource is the one of the form's entity ("resource" option when several share it).
 * Without script, a select of the first items (and the chosen one). The submitted identifier
 * is loaded again: an unknown one is a violation, never a silent null.
 *
 * @extends AbstractType<object|null>
 */
final class AutocompleteType extends AbstractType
{
    /** Items offered without script */
    public const int MAX_CHOICES = 100;

    public function __construct(
        private readonly ResourceRegistry $registry,
        private readonly Autocompleter $autocompleter,
        private readonly UrlGeneratorInterface $urlGenerator,
    ) {
    }

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        // The source depends on the parent form: known once the field is attached to it
        $source = new \ArrayObject();
        $builder->addEventListener(FormEvents::PRE_SET_DATA, function (FormEvent $event) use ($source, $options): void {
            $form = $event->getForm();
            $source->exchangeArray($this->source($form->getRoot()->getConfig()->getDataClass(), (string) ($form->getPropertyPath() ?? $form->getName()), $options));
        });

        $builder->addModelTransformer(new CallbackTransformer(
            fn (mixed $item): string => \is_object($item) ? ($this->autocompleter->describe(self::spec($source), $item)['id'] ?? '') : '',
            function (mixed $id) use ($source): ?object {
                if (null === $id || '' === $id) {
                    return null;
                }

                return (\is_string($id) ? $this->autocompleter->find(self::spec($source), $id) : null)
                    ?? throw new TransformationFailedException('Unknown item.');
            },
        ));
    }

    public function buildView(FormView $view, FormInterface $form, array $options): void
    {
        $spec = $this->source($form->getRoot()->getConfig()->getDataClass(), (string) ($form->getPropertyPath() ?? $form->getName()), $options);
        $choices = $this->autocompleter->search($spec['source'], '', self::MAX_CHOICES);
        $current = $this->autocompleter->describe($spec['source'], \is_object($form->getData()) ? $form->getData() : null);
        $items = $choices['items'];
        if (null !== $current && !\in_array($current, $items, true)) {
            array_unshift($items, $current);
        }

        $view->vars['url'] = $this->urlGenerator->generate('core_autocomplete', ['resource' => $spec['resource'], 'property' => $spec['property']]);
        $view->vars['choices'] = $items;
        $view->vars['complete'] = !$choices['more'];
        $view->vars['placeholder'] = $options['placeholder'] ?? '';
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'compound' => false,
            'resource' => null,
            'placeholder' => '—',
            'invalid_message' => 'This value is not valid.',
        ]);
        $resolver->setAllowedTypes('resource', ['null', 'string']);
        $resolver->setAllowedTypes('placeholder', 'string');
    }

    public function getBlockPrefix(): string
    {
        return 'core_autocomplete';
    }

    /**
     * @param string|null          $dataClass of the root form
     * @param array<string, mixed> $options
     *
     * @return array{resource: string, property: string, source: array{class: class-string, label: string}}
     */
    private function source(?string $dataClass, string $property, array $options): array
    {
        $resource = \is_string($options['resource'] ?? null) ? $options['resource'] : null;
        $definition = null !== $resource
            ? ($this->registry->has($resource) ? $this->registry->get($resource) : null)
            : $this->registry->forEntity((string) $dataClass);
        $source = $definition?->getAutocomplete($property);
        if (!$definition instanceof ResourceDefinition || null === $source) {
            $message = 'Field "%s": AutocompleteType needs a searchable association of a resource, e.g. #[Autocomplete(label: \'name\')] on the property.';

            throw new \LogicException(\sprintf($message, $property));
        }

        return ['resource' => $definition->getName(), 'property' => $property, 'source' => $source];
    }

    /**
     * @param \ArrayObject<string, mixed> $source
     *
     * @return array{class: class-string, label: string}
     */
    private static function spec(\ArrayObject $source): array
    {
        $spec = $source['source'] ?? null;
        if (!\is_array($spec)) {
            throw new \LogicException('AutocompleteType is used before its form was set up.');
        }

        /** @var array{class: class-string, label: string} $spec */
        return $spec;
    }
}

<?php

declare(strict_types=1);

namespace CrudKit\Bundle\Twig\Resource;

use CrudKit\Bundle\Controller\Resource\CrudController;
use CrudKit\Bundle\Resource\Action;
use CrudKit\Bundle\Resource\Field;
use CrudKit\Bundle\Resource\Filter\FilterField;
use CrudKit\Bundle\Resource\Filter\FilterTypes;
use CrudKit\Bundle\Resource\ListState;
use CrudKit\Bundle\Resource\ResourceDefinition;
use CrudKit\Bundle\Resource\ResourcePage;
use CrudKit\Bundle\Resource\ResourceRegistry;
use CrudKit\Bundle\Resource\ResourceSubject;
use CrudKit\Bundle\Vault\SealedValue;
use Symfony\Component\Form\FormView;
use Symfony\Component\PropertyAccess\PropertyAccessorInterface;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;
use Symfony\Contracts\Translation\TranslatableInterface;
use Symfony\Contracts\Translation\TranslatorInterface;
use Twig\Attribute\AsTwigFilter;
use Twig\Attribute\AsTwigFunction;

/**
 * Helpers of the CRUD templates. Labels come from the "resources" translation domain
 * ("resource.product.label", "resource.product.field.category_name"), humanized when missing.
 */
final class ResourceExtension
{
    public function __construct(
        private readonly ResourceRegistry $registry,
        private readonly TranslatorInterface $translator,
        private readonly PropertyAccessorInterface $propertyAccessor,
        private readonly AuthorizationCheckerInterface $authorizationChecker,
        private readonly ListState $listState,
        private readonly FilterTypes $filterTypes,
        private readonly UrlGeneratorInterface $urlGenerator,
    ) {
    }

    /**
     * The filters of a list, ready for their templates: one entry per filter, active or not, the
     * primary ones first in their order. "primary": shown in the row of the list, because it is
     * a primary filter or because it is in use; the others wait behind "more".
     *
     * @return list<array{filter: FilterField, key: string, label: string, template: string, name: string, id: string, active: bool, primary: bool, value: mixed, query: string|array<string>, view: array<string, mixed>, autocomplete: ?string}>
     */
    #[AsTwigFunction('core_filters')]
    public function filters(ResourceDefinition $definition, ResourcePage $page): array
    {
        $primary = $definition->getPrimaryFilters();
        $filters = [...$primary, ...array_filter($definition->getFilters(), static fn (FilterField $filter): bool => !\in_array($filter, $primary, true))];
        $views = [];
        foreach ($filters as $filter) {
            $type = $this->filterTypes->get($filter->type);
            $active = \array_key_exists($filter->path, $page->filters);
            $value = $active ? $page->filters[$filter->path] : null;
            $views[] = [
                'filter' => $filter,
                'key' => $filter->key(),
                'label' => $filter->label ?? $this->translate('resource.' . $definition->getName() . '.field.' . $filter->path, $filter->path),
                'template' => $type->template(),
                'name' => 'f[' . $filter->key() . ']',
                'id' => 'core-filter-' . str_replace('.', '-', $filter->key()),
                'active' => $active,
                'primary' => $active || \in_array($filter, $primary, true),
                'value' => $value,
                'query' => $page->filterQuery[$filter->key()] ?? [],
                'view' => $type->view($filter, $value),
                // Several values at once (#[Filter(multiple: true)]): a select shown as tags
                'multiple' => true === ($filter->options['multiple'] ?? null),
                // Searched as one types when the association is searchable
                'autocomplete' => null !== $definition->getAutocomplete($filter->path)
                    ? $this->urlGenerator->generate('core_autocomplete', ['resource' => $definition->getName(), 'property' => $filter->path])
                    : null,
            ];
        }

        return $views;
    }

    /**
     * URL of the list of a resource with the page, sort and search last used on it.
     */
    #[AsTwigFunction('core_list_url')]
    public function listUrl(ResourceDefinition $definition): string
    {
        return $this->listState->url($definition);
    }

    /**
     * Resources whose list the current user may open, for the navigation.
     *
     * @return list<ResourceDefinition>
     */
    #[AsTwigFunction('core_resources')]
    public function resources(): array
    {
        $resources = [];
        foreach ($this->registry->names() as $name) {
            $definition = $this->registry->get($name);
            if ($this->authorizationChecker->isGranted(Action::Index->attribute(), new ResourceSubject($definition))) {
                $resources[] = $definition;
            }
        }

        return $resources;
    }

    #[AsTwigFunction('core_can')]
    public function can(ResourceDefinition $definition, string $action, ?object $item = null): bool
    {
        $action = Action::from($action);

        return $definition->hasAction($action)
            && $this->authorizationChecker->isGranted($action->attribute(), new ResourceSubject($definition, $item));
    }

    /**
     * Whether an item action is open to the user at all, checked once for a whole list (no
     * query per row). The page of the item checks it again against the item itself.
     */
    #[AsTwigFunction('core_can_any')]
    public function canAny(ResourceDefinition $definition, string $action): bool
    {
        $action = Action::from($action);

        return $definition->hasAction($action)
            && $this->authorizationChecker->isGranted($action->attribute(), ResourceSubject::anyItem($definition));
    }

    /**
     * Bulk actions of the list the user may run, checked once for the page.
     *
     * @return array<string, string> name => translated label
     */
    #[AsTwigFunction('core_bulk_actions')]
    public function bulkActions(ResourceDefinition $definition): array
    {
        $actions = [];
        foreach ($definition->getBulkActions() as $name => $bulk) {
            if ($this->authorizationChecker->isGranted($bulk['requires']->attribute(), ResourceSubject::anyItem($definition))) {
                $actions[$name] = $this->translator->trans($bulk['label'], [], $bulk['translationDomain']);
            }
        }

        return $actions;
    }

    #[AsTwigFunction('core_bulk_token_id')]
    public function bulkTokenId(ResourceDefinition $definition): string
    {
        return CrudController::bulkTokenId($definition);
    }

    /**
     * A field of a form view, inside a section or not.
     */
    #[AsTwigFunction('core_form_field')]
    public function formField(FormView $form, string $name): ?FormView
    {
        if (isset($form->children[$name])) {
            return $form->children[$name];
        }
        foreach ($form->children as $child) {
            if ([] !== $child->children && ($found = $this->formField($child, $name)) instanceof FormView) {
                return $found;
            }
        }

        return null;
    }

    #[AsTwigFunction('core_resource_label')]
    public function resourceLabel(ResourceDefinition $definition): string
    {
        return $this->translate('resource.' . $definition->getName() . '.label', $definition->getName());
    }

    #[AsTwigFunction('core_field_label')]
    public function fieldLabel(ResourceDefinition $definition, Field $field): string
    {
        return $field->label ?? $this->translate('resource.' . $definition->getName() . '.field.' . $field->alias(), $field->alias());
    }

    #[AsTwigFunction('core_field_value')]
    public function fieldValue(object $item, Field $field): mixed
    {
        return $this->propertyAccessor->isReadable($item, $field->path) ? $this->propertyAccessor->getValue($item, $field->path) : null;
    }

    #[AsTwigFunction('core_delete_token_id')]
    public function deleteTokenId(ResourceDefinition $definition, string $id): string
    {
        return CrudController::deleteTokenId($definition, $id);
    }

    /**
     * Display text of a value; escaped by Twig like any other string.
     */
    #[AsTwigFilter('core_format')]
    public function format(mixed $value): string
    {
        return match (true) {
            null === $value, '' === $value => '—',
            SealedValue::parse($value) instanceof SealedValue => $this->translator->trans('core.vault.sealed', [], 'CrudKit'),
            \is_bool($value) => $this->translator->trans($value ? 'core.yes' : 'core.no', [], 'CrudKit'),
            // A date without time (a date column) shows the day only
            $value instanceof \DateTimeInterface => '00:00:00' === $value->format('H:i:s') ? $value->format('Y-m-d') : $value->format('Y-m-d H:i'),
            $value instanceof TranslatableInterface => $value->trans($this->translator),
            $value instanceof \BackedEnum => (string) $value->value,
            $value instanceof \UnitEnum => $value->name,
            \is_scalar($value), $value instanceof \Stringable => (string) $value,
            default => '…',
        };
    }

    /**
     * Whether the value is one only a browser can open: templates/vault/_sealed.html.twig shows it.
     */
    #[AsTwigFunction('core_is_sealed')]
    public function isSealed(mixed $value): bool
    {
        return SealedValue::parse($value) instanceof SealedValue;
    }

    private function translate(string $key, string $fallback): string
    {
        $label = $this->translator->trans($key, [], 'resources');

        return $label === $key ? ucfirst(str_replace('_', ' ', $fallback)) : $label;
    }
}

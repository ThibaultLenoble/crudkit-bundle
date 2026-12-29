<?php

declare(strict_types=1);

namespace CrudKit\Bundle\Resource;

use CrudKit\Bundle\Controller\Resource\CrudController;
use CrudKit\Bundle\Resource\Filter\FilterField;

/**
 * Immutable description of a resource. Built once at compile time by ResourceInterface::definition(),
 * stored in the container as an array, rebuilt on demand for the requested resource only.
 *
 *     ResourceDefinition::create('product', Product::class)
 *         ->form(ProductType::class)
 *         ->listField('name', sortable: true)
 *         ->listField('category.name')
 *         ->search('name')
 *         ->sortBy('name');
 *
 * Sort and search are better declared on the entity (#[Sortable], #[Searchable]): ResourcePass
 * adds them to the definition at compile time.
 */
final class ResourceDefinition
{
    public const string NAME_PATTERN = '/^[a-z][a-z0-9_]{0,49}$/';
    public const int MAX_PER_PAGE = 100;
    public const array PER_PAGE_CHOICES = [10, 25, 50, 100];
    /** Filters shown in the row of a list when primaryFilters() is not called */
    public const int PRIMARY_FILTERS = 4;

    /** @var class-string|null a form type, checked at compile time */
    private ?string $formType = null;

    /** @var list<Field> */
    private array $listFields = [];

    /** @var list<Field> */
    private array $showFields = [];

    /** @var array<string, string> path => SearchMode value */
    private array $searchFields = [];

    /** @var list<FilterField> */
    private array $filters = [];

    /** @var list<string> paths of the filters shown first, in this order */
    private array $primaryFilters = [];

    /** @var array{new: string, edit: string} page reached after a creation and after an edit */
    private array $redirects = ['new' => 'show', 'edit' => 'show'];

    /** @var array<string, array{class: class-string, label: string}> searchable associations: property => target and its label field */
    private array $autocompletes = [];

    /** @var list<string> paths the list may be sorted by, besides the sortable list fields */
    private array $sortFields = [];

    private ?string $sortField = null;

    private string $sortDirection = 'asc';

    private int $perPage = 25;

    /** @var array<string, string> action => role */
    private array $roles = [];

    /** @var list<Action> */
    private array $actions;

    /** @var class-string<CrudController> */
    private string $controller = CrudController::class;

    /** @var array<string, string> action => template */
    private array $templates = [];

    private bool $api = false;

    /** @var array{group: string, order: int, icon: ?string, visible: bool} */
    private array $menu = ['group' => 'content', 'order' => 0, 'icon' => null, 'visible' => true];

    private bool $audited = true;

    /** @var list<string> */
    private array $bulkEditFields = [];

    /** @var array<string, array{label: string, requires: string, translationDomain: string}> by name, from #[AsBulkAction] */
    private array $bulkActions = [];

    /**
     * @param class-string $entityClass
     */
    private function __construct(
        private readonly string $name,
        private readonly string $entityClass,
        private readonly string $defaultRole,
    ) {
        if (1 !== preg_match(self::NAME_PATTERN, $name)) {
            throw new \InvalidArgumentException(\sprintf('Invalid resource name "%s": lowercase letters, digits and underscores, starting with a letter.', $name));
        }

        $this->actions = Action::cases();
    }

    /**
     * @param class-string $entityClass
     * @param string       $role        role required for every action, unless role() says otherwise
     */
    public static function create(string $name, string $entityClass, string $role = 'ROLE_ADMIN'): self
    {
        return new self($name, $entityClass, self::assertRole($role));
    }

    /**
     * @param class-string $formType a Symfony form type
     */
    public function form(string $formType): self
    {
        $clone = clone $this;
        $clone->formType = $formType;

        return $clone;
    }

    public function listField(string $path, ?string $label = null, bool $sortable = false): self
    {
        $clone = clone $this;
        $clone->listFields[] = new Field($path, $label, $sortable);

        return $clone;
    }

    /**
     * Lines of the detail page; the list fields when none is given.
     */
    public function showField(string $path, ?string $label = null): self
    {
        $clone = clone $this;
        $clone->showFields[] = new Field($path, $label);

        return $clone;
    }

    /**
     * Fields searched by the list search box (case-insensitive "contains").
     */
    public function search(string ...$paths): self
    {
        $clone = $this;
        foreach ($paths as $path) {
            $clone = $clone->searchField($path);
        }

        return $clone === $this ? clone $this : $clone;
    }

    public function searchField(string $path, SearchMode $mode = SearchMode::Contains): self
    {
        $clone = clone $this;
        $clone->searchFields[new Field($path)->path] = $mode->value;

        return $clone;
    }

    /**
     * A filter of the list (better declared with #[Filter] on the entity).
     *
     * @param array<string, scalar|null> $options
     */
    public function filter(string $path, string $type, ?string $label = null, array $options = []): self
    {
        $clone = clone $this;
        $clone->filters = array_values(array_filter($clone->filters, static fn (FilterField $filter): bool => $filter->path !== $path));
        $clone->filters[] = new FilterField($path, $type, $label, $options);

        return $clone;
    }

    /**
     * The filters shown in the row of the list, in this order: ->primaryFilters('category',
     * 'price'). The others wait behind "more". Without it, the first four declared are shown.
     * A filter in use is always shown.
     */
    public function primaryFilters(string ...$paths): self
    {
        $clone = clone $this;
        $clone->primaryFilters = array_values(array_unique($paths));

        return $clone;
    }

    /**
     * @return list<string> as given to primaryFilters(), empty when not called
     */
    public function getPrimaryFilterPaths(): array
    {
        return $this->primaryFilters;
    }

    /**
     * The filters shown first in the list: those of primaryFilters(), else the first four declared.
     *
     * @return list<FilterField>
     */
    public function getPrimaryFilters(): array
    {
        if ([] === $this->primaryFilters) {
            return \array_slice($this->filters, 0, self::PRIMARY_FILTERS);
        }

        $byPath = array_column(array_map(static fn (FilterField $filter): array => [$filter->path, $filter], $this->filters), 1, 0);

        return array_values(array_filter(array_map(static fn (string $path): ?FilterField => $byPath[$path] ?? null, $this->primaryFilters)));
    }

    /**
     * Items of a to-one association searched by their label, in filters and forms (better
     * declared with #[Autocomplete] or #[Filter(path: ...)] on the entity).
     *
     * @param class-string $class target entity
     */
    public function autocomplete(string $property, string $class, string $label): self
    {
        new Field($property . '.' . $label);
        $clone = clone $this;
        $clone->autocompletes[$property] = ['class' => $class, 'label' => $label];

        return $clone;
    }

    /**
     * @return array{class: class-string, label: string}|null
     */
    public function getAutocomplete(string $property): ?array
    {
        return $this->autocompletes[$property] ?? null;
    }

    /**
     * @return array<string, array{class: class-string, label: string}>
     */
    public function getAutocompletes(): array
    {
        return $this->autocompletes;
    }

    /**
     * @return list<FilterField>
     */
    public function getFilters(): array
    {
        return $this->filters;
    }

    /**
     * Paths the list may be sorted by, shown in the list or not.
     */
    public function sortable(string ...$paths): self
    {
        $clone = clone $this;
        foreach ($paths as $path) {
            $path = new Field($path)->path;
            if (!\in_array($path, $clone->sortFields, true)) {
                $clone->sortFields[] = $path;
            }
        }

        return $clone;
    }

    public function sortBy(string $path, string $direction = 'asc'): self
    {
        if (!\in_array($direction, ['asc', 'desc'], true)) {
            throw new \InvalidArgumentException(\sprintf('Invalid sort direction "%s": "asc" or "desc".', $direction));
        }

        $clone = clone $this;
        $clone->sortField = new Field($path)->path;
        $clone->sortDirection = $direction;

        return $clone;
    }

    /**
     * Page reached after saving: the list (as it was left), the detail, the edit form, or a new
     * form (to add several items in a row). The detail by default; the list when the target is
     * disabled or refused to the user.
     *
     *     ->redirectAfter(new: Action::New, edit: Action::Index)
     */
    public function redirectAfter(?Action $new = null, ?Action $edit = null): self
    {
        $clone = clone $this;
        foreach (['new' => $new, 'edit' => $edit] as $after => $target) {
            if (!$target instanceof Action) {
                continue;
            }
            if (!\in_array($target, [Action::Index, Action::Show, Action::Edit, Action::New], true)) {
                throw new \InvalidArgumentException(\sprintf('After saving, "%s" is not a page: index, show, edit or new.', $target->value));
            }
            $clone->redirects[$after] = $target->value;
        }

        return $clone;
    }

    /**
     * Page reached after the save of a form: Action::New or Action::Edit.
     */
    public function getRedirectAfter(Action $form): Action
    {
        return Action::from(Action::New === $form ? $this->redirects['new'] : $this->redirects['edit']);
    }

    /**
     * Page sizes the caller may choose (perPage=50), the default one of the resource included.
     *
     * @return list<int>
     */
    public function getPerPageChoices(): array
    {
        $choices = array_values(array_unique([...self::PER_PAGE_CHOICES, $this->perPage]));
        sort($choices);

        return $choices;
    }

    public function perPage(int $perPage): self
    {
        if ($perPage < 1 || $perPage > self::MAX_PER_PAGE) {
            throw new \InvalidArgumentException(\sprintf('Items per page must be between 1 and %d, %d given.', self::MAX_PER_PAGE, $perPage));
        }

        $clone = clone $this;
        $clone->perPage = $perPage;

        return $clone;
    }

    /**
     * Role required for one action, e.g. role(Action::Delete, 'ROLE_SUPER_ADMIN').
     */
    public function role(Action $action, string $role): self
    {
        $clone = clone $this;
        $clone->roles[$action->value] = self::assertRole($role);

        return $clone;
    }

    /**
     * Restricts the available actions, e.g. actions(Action::Index, Action::Show) for read only.
     */
    public function actions(Action ...$actions): self
    {
        if ([] === $actions) {
            throw new \InvalidArgumentException('A resource needs at least one action.');
        }

        $clone = clone $this;
        $clone->actions = array_values(array_unique($actions, \SORT_REGULAR));

        return $clone;
    }

    /**
     * @param class-string<CrudController> $controller a subclass of CrudController
     */
    public function controller(string $controller): self
    {
        $clone = clone $this;
        $clone->controller = $controller;

        return $clone;
    }

    public function template(Action $action, string $template): self
    {
        $clone = clone $this;
        $clone->templates[$action->value] = $template;

        return $clone;
    }

    /**
     * Exposes the resource on the JSON API (same voters, form and fields as the back-office).
     */
    public function api(): self
    {
        $clone = clone $this;
        $clone->api = true;

        return $clone;
    }

    /**
     * Place of the resource in the admin menu: group (translated as "menu.group.<group>" in the
     * "resources" domain), order inside the group, icon of the sprite. visible: false leaves it out.
     */
    public function menu(string $group = 'content', int $order = 0, ?string $icon = null, bool $visible = true): self
    {
        if (1 !== preg_match('/^[a-z][a-z0-9_]{0,49}$/', $group)) {
            throw new \InvalidArgumentException(\sprintf('Invalid menu group "%s": lowercase letters, digits and _.', $group));
        }
        if (null !== $icon && 1 !== preg_match('/^[a-z][a-z0-9-]{0,49}$/', $icon)) {
            throw new \InvalidArgumentException(\sprintf('Invalid icon "%s".', $icon));
        }

        $clone = clone $this;
        $clone->menu = ['group' => $group, 'order' => $order, 'icon' => $icon, 'visible' => $visible];

        return $clone;
    }

    /**
     * Properties that may be changed on many items at once, from the list: ->bulkEdit('active',
     * 'category'). Each one must be a field of the resource form. None by default.
     */
    public function bulkEdit(string ...$properties): self
    {
        foreach ($properties as $property) {
            if (1 !== preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', $property)) {
                throw new \InvalidArgumentException(\sprintf('Invalid bulk edit property "%s": a property of the entity, not a path.', $property));
            }
        }

        $clone = clone $this;
        $clone->bulkEditFields = array_values(array_unique($properties));

        return $clone;
    }

    /**
     * @return list<string>
     */
    public function getBulkEditFields(): array
    {
        return $this->bulkEditFields;
    }

    /**
     * An action of the application on many items (#[AsBulkAction]), added at compile time.
     *
     * @internal
     */
    public function withBulkAction(string $name, string $label, Action $requires, string $translationDomain): self
    {
        $clone = clone $this;
        $clone->bulkActions[$name] = ['label' => $label, 'requires' => $requires->value, 'translationDomain' => $translationDomain];

        return $clone;
    }

    /**
     * Actions on many items: "delete" with the delete action, "edit" with bulkEdit() and the edit
     * action, then those of the application. Each one names the action its items require.
     *
     * @return array<string, array{label: string, requires: Action, translationDomain: string}>
     */
    public function getBulkActions(): array
    {
        $actions = [];
        if ($this->hasAction(Action::Delete)) {
            $actions['delete'] = ['label' => 'core.crud.bulk.delete', 'requires' => Action::Delete, 'translationDomain' => 'CrudKit'];
        }
        if ([] !== $this->bulkEditFields && $this->hasAction(Action::Edit)) {
            $actions['edit'] = ['label' => 'core.crud.bulk.edit', 'requires' => Action::Edit, 'translationDomain' => 'CrudKit'];
        }
        foreach ($this->bulkActions as $name => $action) {
            $actions[$name] = ['label' => $action['label'], 'requires' => Action::from($action['requires']), 'translationDomain' => $action['translationDomain']];
        }

        return $actions;
    }

    public function bulkRouteName(): string
    {
        return 'core_' . $this->name . '_bulk';
    }

    public function apiBulkRouteName(): string
    {
        return 'core_api_' . $this->name . '_bulk';
    }

    /**
     * Creations, changes and deletions of the items go to the activity log (the default).
     * audit(false) leaves them out, for a resource written too often to keep a trace of.
     */
    public function audit(bool $enabled = true): self
    {
        $clone = clone $this;
        $clone->audited = $enabled;

        return $clone;
    }

    public function isAudited(): bool
    {
        return $this->audited;
    }

    /**
     * @return array{group: string, order: int, icon: ?string, visible: bool}
     */
    public function getMenu(): array
    {
        return $this->menu;
    }

    public function hasApi(): bool
    {
        return $this->api;
    }

    public function apiRouteName(Action $action): string
    {
        return 'core_api_' . $this->name . '_' . $action->value;
    }

    public function getName(): string
    {
        return $this->name;
    }

    /**
     * @return class-string
     */
    public function getEntityClass(): string
    {
        return $this->entityClass;
    }

    /**
     * @return class-string|null
     */
    public function getFormType(): ?string
    {
        return $this->formType;
    }

    /**
     * @return list<Field>
     */
    public function getListFields(): array
    {
        return $this->listFields;
    }

    /**
     * @return list<Field>
     */
    public function getShowFields(): array
    {
        return [] === $this->showFields ? $this->listFields : $this->showFields;
    }

    /**
     * @return list<string>
     */
    public function getSearchFields(): array
    {
        return array_keys($this->searchFields);
    }

    public function getSearchMode(string $path): SearchMode
    {
        return SearchMode::tryFrom($this->searchFields[$path] ?? '') ?? SearchMode::Contains;
    }

    /**
     * Every path the list may be sorted by: the whitelist checked against the request.
     *
     * @return list<string>
     */
    public function getSortablePaths(): array
    {
        $paths = $this->sortFields;
        foreach ($this->listFields as $field) {
            if ($field->sortable) {
                $paths[] = $field->path;
            }
        }
        if (null !== $this->sortField) {
            $paths[] = $this->sortField;
        }

        return array_values(array_unique($paths));
    }

    public function getSortField(): ?string
    {
        return $this->sortField;
    }

    public function getSortDirection(): string
    {
        return $this->sortDirection;
    }

    public function getPerPage(): int
    {
        return $this->perPage;
    }

    public function getRole(Action $action): string
    {
        return $this->roles[$action->value] ?? $this->defaultRole;
    }

    public function hasAction(Action $action): bool
    {
        return \in_array($action, $this->actions, true);
    }

    /**
     * @return list<Action>
     */
    public function getActions(): array
    {
        return $this->actions;
    }

    /**
     * @return class-string<CrudController>
     */
    public function getController(): string
    {
        return $this->controller;
    }

    public function getTemplate(Action $action): string
    {
        return $this->templates[$action->value] ?? '@CrudKit/crud/' . $action->value . '.html.twig';
    }

    public function routeName(Action $action): string
    {
        return 'core_' . $this->name . '_' . $action->value;
    }

    /**
     * Fields the list may be sorted by: whitelist checked against the request.
     */
    public function isSortable(string $path): bool
    {
        return \in_array($path, $this->getSortablePaths(), true);
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'name' => $this->name,
            'entityClass' => $this->entityClass,
            'defaultRole' => $this->defaultRole,
            'formType' => $this->formType,
            'listFields' => array_map(static fn (Field $field): array => $field->toArray(), $this->listFields),
            'showFields' => array_map(static fn (Field $field): array => $field->toArray(), $this->showFields),
            'searchFields' => $this->searchFields,
            'sortFields' => $this->sortFields,
            'autocompletes' => $this->autocompletes,
            'filters' => array_map(static fn (FilterField $filter): array => $filter->toArray(), $this->filters),
            'primaryFilters' => $this->primaryFilters,
            'sortField' => $this->sortField,
            'sortDirection' => $this->sortDirection,
            'perPage' => $this->perPage,
            'roles' => $this->roles,
            'actions' => array_map(static fn (Action $action): string => $action->value, $this->actions),
            'controller' => $this->controller,
            'templates' => $this->templates,
            'api' => $this->api,
            'redirects' => $this->redirects,
            'menu' => $this->menu,
            'audited' => $this->audited,
            'bulkEditFields' => $this->bulkEditFields,
            'bulkActions' => $this->bulkActions,
        ];
    }

    /**
     * @param array<string, mixed> $data produced by toArray()
     */
    public static function fromArray(array $data): self
    {
        /** @var array{name: string, entityClass: class-string, defaultRole: string, formType: class-string|null, listFields: list<array{path: string, label: ?string, sortable: bool}>, showFields: list<array{path: string, label: ?string, sortable: bool}>, searchFields: array<string, string>, sortFields: list<string>, autocompletes: array<string, array{class: class-string, label: string}>, filters: list<array{path: string, type: string, label: ?string, options: array<string, scalar|null>}>, primaryFilters: list<string>, sortField: ?string, sortDirection: string, perPage: int, roles: array<string, string>, actions: list<string>, controller: class-string<CrudController>, templates: array<string, string>, api: bool, redirects: array{new: string, edit: string}, menu: array{group: string, order: int, icon: ?string, visible: bool}, audited: bool, bulkEditFields: list<string>, bulkActions: array<string, array{label: string, requires: string, translationDomain: string}>} $data */
        $definition = new self($data['name'], $data['entityClass'], $data['defaultRole']);
        $definition->formType = $data['formType'];
        $definition->listFields = array_map(Field::fromArray(...), $data['listFields']);
        $definition->showFields = array_map(Field::fromArray(...), $data['showFields']);
        $definition->searchFields = $data['searchFields'];
        $definition->sortFields = $data['sortFields'];
        $definition->autocompletes = $data['autocompletes'];
        $definition->filters = array_map(FilterField::fromArray(...), $data['filters']);
        $definition->primaryFilters = $data['primaryFilters'];
        $definition->sortField = $data['sortField'];
        $definition->sortDirection = $data['sortDirection'];
        $definition->perPage = $data['perPage'];
        $definition->roles = $data['roles'];
        $definition->actions = array_map(Action::from(...), $data['actions']);
        $definition->controller = $data['controller'];
        $definition->templates = $data['templates'];
        $definition->api = $data['api'];
        $definition->redirects = $data['redirects'];
        $definition->menu = $data['menu'];
        $definition->audited = $data['audited'];
        $definition->bulkEditFields = $data['bulkEditFields'];
        $definition->bulkActions = $data['bulkActions'];

        return $definition;
    }

    private static function assertRole(string $role): string
    {
        if (1 !== preg_match('/^ROLE_[A-Z0-9_]+$/', $role)) {
            throw new \InvalidArgumentException(\sprintf('Invalid role "%s".', $role));
        }

        return $role;
    }
}

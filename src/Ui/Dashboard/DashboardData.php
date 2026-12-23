<?php

declare(strict_types=1);

namespace CrudKit\Bundle\Ui\Dashboard;

use CrudKit\Bundle\Resource\Action;
use CrudKit\Bundle\Resource\ListQuery;
use CrudKit\Bundle\Resource\ResourceDefinition;
use CrudKit\Bundle\Resource\ResourceLister;
use CrudKit\Bundle\Resource\ResourceRegistry;
use CrudKit\Bundle\Resource\ResourceSubject;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;
use Symfony\Contracts\Translation\TranslatableInterface;

/**
 * Data of the common tiles, through the list of a resource: its displayed columns, its whitelisted
 * filters (by filter key, the f[...] of the list URL) and its voter. Without the right to list the
 * resource, every method returns null: the tile hides.
 */
final readonly class DashboardData
{
    public const int MAX_LATEST = 20;

    public function __construct(
        private ResourceRegistry $registry,
        private ResourceLister $lister,
        private AuthorizationCheckerInterface $authorizationChecker,
        private UrlGeneratorInterface $urlGenerator,
    ) {
    }

    /**
     * Number of items matching the filters: one COUNT query.
     *
     * @param array<string, string|array<string>> $filters
     */
    public function count(string $resource, array $filters = []): ?int
    {
        $definition = $this->listable($resource);

        return $definition instanceof ResourceDefinition ? $this->lister->total($definition, new ListQuery(filters: $filters)) : null;
    }

    /**
     * Context of @CrudKit/dashboard/stat.html.twig: the count, linked to the filtered list.
     *
     * @param array<string, string|array<string>> $filters
     *
     * @return array{label: string|TranslatableInterface, value: int, url: string, icon: ?string}|null
     */
    public function stat(string $resource, string|TranslatableInterface $label, array $filters = [], ?string $icon = null): ?array
    {
        $definition = $this->listable($resource);
        if (!$definition instanceof ResourceDefinition) {
            return null;
        }
        $query = new ListQuery(filters: $filters);

        return [
            'label' => $label,
            'value' => $this->lister->total($definition, $query),
            'url' => $this->urlGenerator->generate($definition->routeName(Action::Index), [] === $filters ? [] : ['f' => $filters]),
            'icon' => $icon ?? $definition->getMenu()['icon'],
        ];
    }

    /**
     * Context of @CrudKit/dashboard/latest.html.twig: the first items of the list, newest first
     * by default (the sort field must be sortable in the resource). One query, no count. Each item
     * shows $title (a list field path, else the first one), and beside it $detail (else the second).
     *
     * @param array<string, string|array<string>> $filters
     *
     * @return array{label: string|TranslatableInterface, definition: ResourceDefinition, rows: list<array<string, mixed>>, url: string, link: ?string, title: string, detail: ?string}|null
     */
    public function latest(
        string $resource,
        string|TranslatableInterface $label,
        int $limit = 5,
        ?string $sort = null,
        string $direction = 'desc',
        array $filters = [],
        ?string $title = null,
        ?string $detail = null,
    ): ?array {
        if ($limit < 1 || $limit > self::MAX_LATEST) {
            throw new \InvalidArgumentException(\sprintf('The limit must be between 1 and %d, %d given.', self::MAX_LATEST, $limit));
        }
        $definition = $this->listable($resource);
        if (!$definition instanceof ResourceDefinition) {
            return null;
        }

        $aliases = [];
        foreach ($definition->getListFields() as $field) {
            $aliases[$field->path] = $field->alias();
        }
        $columns = array_values($aliases);
        $alias = static fn (?string $path, ?string $default): ?string => null === $path
            ? $default
            : $aliases[$path] ?? throw new \LogicException(\sprintf('"%s" is not a list field of the "%s" resource.', $path, $resource));

        return [
            'label' => $label,
            'definition' => $definition,
            'rows' => $this->lister->first($definition, new ListQuery(sort: $sort, direction: $direction, filters: $filters), $limit),
            'url' => $this->urlGenerator->generate($definition->routeName(Action::Index), null === $sort ? [] : ['sort' => $sort, 'direction' => $direction]),
            'link' => $this->linkAction($definition),
            'title' => $alias($title, $columns[0] ?? null) ?? throw new \LogicException(\sprintf('The "%s" resource has no list field.', $resource)),
            'detail' => $alias($detail, $columns[1] ?? null),
        ];
    }

    private function listable(string $resource): ?ResourceDefinition
    {
        if (!$this->registry->has($resource)) {
            throw new \LogicException(\sprintf('A dashboard widget uses "%s", but no resource has this name.', $resource));
        }
        $definition = $this->registry->get($resource);

        return $this->can($definition, Action::Index) ? $definition : null;
    }

    /**
     * Route name of the page each item links to: its detail, else its form, else none.
     */
    private function linkAction(ResourceDefinition $definition): ?string
    {
        foreach ([Action::Show, Action::Edit] as $action) {
            if ($this->can($definition, $action)) {
                return $definition->routeName($action);
            }
        }

        return null;
    }

    private function can(ResourceDefinition $definition, Action $action): bool
    {
        // The list without an item, an item page for any item: the voter refuses a mix of both
        $subject = $action->needsSubject() ? ResourceSubject::anyItem($definition) : new ResourceSubject($definition);

        return $definition->hasAction($action) && $this->authorizationChecker->isGranted($action->attribute(), $subject);
    }
}

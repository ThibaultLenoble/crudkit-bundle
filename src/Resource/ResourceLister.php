<?php

declare(strict_types=1);

namespace CrudKit\Bundle\Resource;

use CrudKit\Bundle\Resource\Filter\FilterTypes;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Mapping\ClassMetadata;
use Doctrine\ORM\QueryBuilder;
use Doctrine\Persistence\ManagerRegistry;

/**
 * Lists a resource with at most two queries (rows, then count when needed), whatever the
 * number of items and associations: only the listed columns are selected, as scalars (no
 * entity hydration), and each association is joined once. Sort, search and filter fields come
 * from the definition, never from the request.
 */
final class ResourceLister
{
    private const string ID_ALIAS = '__id';
    /** Set when the list also holds items the user only reads (ItemOwnership): 1 for their own */
    private const string MINE_ALIAS = '__mine';
    private const array SEARCHABLE_TYPES = ['string', 'text', 'ascii_string'];

    public function __construct(
        private readonly ManagerRegistry $doctrine,
        private readonly FilterTypes $filterTypes,
        private readonly ItemOwnership $ownership,
    ) {
    }

    public function list(ResourceDefinition $definition, ListQuery $query): ResourcePage
    {
        [$builder, $countBuilder, $metadata, $sort, $direction, $search, $filters, $filterQuery] = $this->prepare($definition, $query);

        // Only a size offered by the definition: no huge page from the URL
        $perPage = \in_array($query->perPage, $definition->getPerPageChoices(), true) ? $query->perPage : $definition->getPerPage();
        /** @var list<array<string, mixed>> $rows */
        $rows = $builder->setFirstResult(($query->page - 1) * $perPage)->setMaxResults($perPage)->getQuery()->getArrayResult();

        // First page not full: the count is known without asking the database
        $total = 1 === $query->page && \count($rows) < $perPage
            ? \count($rows)
            : $this->count($countBuilder, $metadata);

        $chosenPerPage = $perPage !== $definition->getPerPage() ? $perPage : null;

        return new ResourcePage($rows, $total, $query->page, $perPage, $sort ?? '', $direction, $search, $filters, $filterQuery, $chosenPerPage);
    }

    /**
     * The first rows of the list, in its order or the one asked: one query, no count (a dashboard
     * preview). The limit comes from code, never from the request.
     *
     * @return list<array<string, mixed>> rows like those of list()
     */
    public function first(ResourceDefinition $definition, ListQuery $query, int $limit): array
    {
        if ($limit < 1 || $limit > ResourceDefinition::MAX_PER_PAGE) {
            throw new \InvalidArgumentException(\sprintf('The limit must be between 1 and %d, %d given.', ResourceDefinition::MAX_PER_PAGE, $limit));
        }
        [$builder] = $this->prepare($definition, $query);
        /** @var list<array<string, mixed>> $rows */
        $rows = $builder->setMaxResults($limit)->getQuery()->getArrayResult();

        return $rows;
    }

    /**
     * Number of items matching the search and filters of the query: one COUNT query.
     */
    public function total(ResourceDefinition $definition, ListQuery $query): int
    {
        [, $countBuilder, $metadata] = $this->prepare($definition, $query);

        return $this->count($countBuilder, $metadata);
    }

    /**
     * Rows query (with its order) and count query of a list, from the whitelists of the definition.
     *
     * @return array{QueryBuilder, QueryBuilder, ClassMetadata<object>, ?string, string, string, array<string, mixed>, array<string, string|array<string>>}
     */
    private function prepare(ResourceDefinition $definition, ListQuery $query): array
    {
        $entityManager = $this->entityManager($definition);
        $metadata = $entityManager->getClassMetadata($definition->getEntityClass());

        $builder = $entityManager->createQueryBuilder()
            ->from($definition->getEntityClass(), 'e')
            ->select('e.' . $metadata->getSingleIdentifierFieldName() . ' AS ' . self::ID_ALIAS);

        $this->ownership->restrict($builder, 'e', $definition->getEntityClass());
        $mine = $this->ownership->mineExpression('e', $definition->getEntityClass());
        if (null !== $mine) {
            $builder->addSelect($mine . ' AS ' . self::MINE_ALIAS);
        }

        foreach ($definition->getListFields() as $field) {
            $builder->addSelect($this->expression($field->path, $metadata, $builder, $entityManager) . ' AS ' . $field->alias());
        }

        $search = $query->search;
        if ('' !== $search && [] !== $definition->getSearchFields()) {
            $conditions = [];
            $modes = [];
            foreach ($definition->getSearchFields() as $path) {
                $expression = 'LOWER(' . $this->expression($path, $metadata, $builder, $entityManager, searchable: true) . ')';
                $mode = $definition->getSearchMode($path);
                $modes[$mode->value] = $mode;
                $conditions[] = SearchMode::Exact === $mode
                    ? $expression . ' = :core_search_exact'
                    : $expression . ' LIKE :core_search_' . $mode->value . " ESCAPE '!'";
            }

            // "!" escapes the LIKE wildcards typed by the user: "50%" searches "50%", not "50..."
            $value = mb_strtolower($search);
            $like = str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $value);
            $builder->andWhere(implode(' OR ', $conditions));
            foreach ($modes as $mode) {
                $builder->setParameter('core_search_' . $mode->value, match ($mode) {
                    SearchMode::Contains => '%' . $like . '%',
                    SearchMode::StartsWith => $like . '%',
                    SearchMode::Exact => $value,
                });
            }
        } else {
            $search = '';
        }

        // Only the filters of the definition; each value is checked by its type first
        $filters = [];
        $filterQuery = [];
        foreach ($definition->getFilters() as $index => $filter) {
            if (!\array_key_exists($filter->key(), $query->filters)) {
                continue;
            }
            $type = $this->filterTypes->get($filter->type);
            $value = $type->normalize($filter, $query->filters[$filter->key()]);
            if (null === $value) {
                continue;
            }
            $type->apply($builder, $filter, $this->expression($filter->path, $metadata, $builder, $entityManager), $value, 'core_filter_' . $index);
            $filters[$filter->path] = $value;
            $filterQuery[$filter->key()] = $type->toQuery($filter, $value);
        }

        [$sort, $direction] = $this->sort($definition, $query);
        $countBuilder = clone $builder;

        $order = 'desc' === $direction ? \SortDirection::Descending : \SortDirection::Ascending;
        if (null !== $sort) {
            $builder->orderBy($this->expression($sort, $metadata, $builder, $entityManager), $order);
        }
        // Stable order between pages, even on equal sort values
        $builder->addOrderBy('e.' . $metadata->getSingleIdentifierFieldName(), $order);

        return [$builder, $countBuilder, $metadata, $sort, $direction, $search, $filters, $filterQuery];
    }

    /**
     * DQL expression of a field path, joining its association once ("category.name" => "j_category.name").
     *
     * @param ClassMetadata<object> $metadata
     */
    private function expression(string $path, ClassMetadata $metadata, QueryBuilder $builder, EntityManagerInterface $entityManager, bool $searchable = false): string
    {
        $field = new Field($path);
        $property = $field->property();

        if (null === $field->association()) {
            if ($metadata->hasAssociation($property) && $metadata->isSingleValuedAssociation($property)) {
                return 'IDENTITY(e.' . $property . ')';
            }
            if (!$metadata->hasField($property)) {
                throw new \LogicException(\sprintf('%s::$%s is not a mapped field.', $metadata->getName(), $property));
            }
            $this->assertSearchable($searchable, $metadata, $property);

            return 'e.' . $property;
        }

        if (!$metadata->hasAssociation($property) || !$metadata->isSingleValuedAssociation($property)) {
            throw new \LogicException(\sprintf('%s::$%s is not a to-one association: only those can be listed (no row multiplication).', $metadata->getName(), $property));
        }

        $alias = 'j_' . $property;
        if (!\in_array($alias, $builder->getAllAliases(), true)) {
            $builder->leftJoin('e.' . $property, $alias);
        }

        $target = $entityManager->getClassMetadata($metadata->getAssociationTargetClass($property));
        $targetProperty = substr($path, \strlen($property) + 1);
        if (!$target->hasField($targetProperty)) {
            throw new \LogicException(\sprintf('%s::$%s is not a mapped field.', $target->getName(), $targetProperty));
        }
        $this->assertSearchable($searchable, $target, $targetProperty);

        return $alias . '.' . $targetProperty;
    }

    /**
     * @param ClassMetadata<object> $metadata
     */
    private function assertSearchable(bool $searchable, ClassMetadata $metadata, string $property): void
    {
        if ($searchable && !\in_array($metadata->getTypeOfField($property), self::SEARCHABLE_TYPES, true)) {
            throw new \LogicException(\sprintf('%s::$%s is not a text column: it cannot be searched.', $metadata->getName(), $property));
        }
    }

    /**
     * @return array{?string, 'asc'|'desc'}
     */
    private function sort(ResourceDefinition $definition, ListQuery $query): array
    {
        if (null !== $query->sort && $definition->isSortable($query->sort)) {
            return [$query->sort, 'desc' === $query->direction ? 'desc' : 'asc'];
        }

        $direction = $query->direction ?? $definition->getSortDirection();

        return [$definition->getSortField(), 'desc' === $direction ? 'desc' : 'asc'];
    }

    /**
     * @param ClassMetadata<object> $metadata
     */
    private function count(QueryBuilder $builder, ClassMetadata $metadata): int
    {
        $result = $builder
            ->select('COUNT(e.' . $metadata->getSingleIdentifierFieldName() . ')')
            ->getQuery()
            ->getSingleScalarResult();

        return is_numeric($result) ? (int) $result : 0;
    }

    private function entityManager(ResourceDefinition $definition): EntityManagerInterface
    {
        $entityManager = $this->doctrine->getManagerForClass($definition->getEntityClass());
        if (!$entityManager instanceof EntityManagerInterface) {
            throw new \LogicException(\sprintf('%s is not a Doctrine ORM entity.', $definition->getEntityClass()));
        }

        return $entityManager;
    }
}

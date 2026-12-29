<?php

declare(strict_types=1);

namespace CrudKit\Bundle\Resource\Filter\Type;

use CrudKit\Bundle\Resource\Filter\AsFilterType;
use CrudKit\Bundle\Resource\Filter\FilterField;
use CrudKit\Bundle\Resource\Filter\FilterTypeInterface;
use CrudKit\Bundle\Resource\ItemOwnership;
use Doctrine\DBAL\Types\ConversionException;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\QueryBuilder;
use Doctrine\Persistence\ManagerRegistry;
use Symfony\Component\PropertyAccess\PropertyAccessorInterface;

/**
 * One or several items of a to-one association (option "class", the target; option "label",
 * the field naming its items, else __toString): f[category][]=<id>.
 * The identifiers are loaded first: an unknown or malformed one is dropped.
 */
#[AsFilterType('entity')]
final class EntityFilter implements FilterTypeInterface
{
    public const int MAX_ITEMS = 50;

    /** Items offered in the list of the filter (the autocompletion lifts this limit) */
    public const int MAX_CHOICES = 100;

    public function __construct(
        private readonly ManagerRegistry $doctrine,
        private readonly PropertyAccessorInterface $propertyAccessor,
        private readonly ItemOwnership $ownership,
    ) {
    }

    /**
     * @return list<object>|null
     */
    public function normalize(FilterField $filter, mixed $raw): ?array
    {
        $ids = array_values(array_unique(array_filter(
            \is_array($raw) ? \array_slice($raw, 0, self::MAX_ITEMS) : [$raw],
            static fn (mixed $id): bool => \is_string($id) && 1 === preg_match('/^[A-Za-z0-9_-]{1,64}$/', $id),
        )));
        if ([] === $ids) {
            return null;
        }

        [$entityManager, $class] = $this->target($filter);
        $metadata = $entityManager->getClassMetadata($class);
        try {
            $items = $entityManager->getRepository($class)->findBy([$metadata->getSingleIdentifierFieldName() => $ids]);
        } catch (ConversionException) {
            return null;
        }

        $items = array_values(array_filter($items, $this->ownership->canRead(...)));

        return [] === $items ? null : $items;
    }

    public function apply(QueryBuilder $builder, FilterField $filter, string $expression, mixed $value, string $parameter): void
    {
        // The association itself, so that Doctrine converts the identifiers to their column type
        $builder->andWhere(($builder->getRootAliases()[0] ?? 'e') . '.' . $filter->path . ' IN (:' . $parameter . ')')
            ->setParameter($parameter, \is_array($value) ? $value : []);
    }

    public function toQuery(FilterField $filter, mixed $value): array
    {
        return array_keys($this->labels($filter, \is_array($value) ? $value : []));
    }

    public function template(): string
    {
        return '@CrudKit/filter/entity.html.twig';
    }

    public function view(FilterField $filter, mixed $value): array
    {
        [$entityManager, $class] = $this->target($filter);
        $label = $filter->option('label');
        $builder = $entityManager->createQueryBuilder()->select('t')->from($class, 't')->setMaxResults(self::MAX_CHOICES);
        $this->ownership->restrict($builder, 't', $class);
        if (null !== $label) {
            $builder->orderBy('t.' . $label);
        }
        /** @var list<object> $items */
        $items = $builder->getQuery()->getResult();
        $selected = $this->labels($filter, \is_array($value) ? $value : []);

        // The chosen items stay offered even past the first ones
        return [
            'choices' => $selected + $this->labels($filter, $items),
            'selected' => array_keys($selected),
            // Every item is offered: the search can stay in the page
            'complete' => \count($items) < self::MAX_CHOICES,
        ];
    }

    public function openApi(FilterField $filter): array
    {
        return ['[]' => ['type' => 'string', 'description' => 'Identifier']];
    }

    /**
     * @param array<mixed> $items
     *
     * @return array<string, string> id => label
     */
    private function labels(FilterField $filter, array $items): array
    {
        [$entityManager] = $this->target($filter);
        $label = $filter->option('label');
        $labels = [];
        foreach ($items as $item) {
            if (!\is_object($item)) {
                continue;
            }
            $id = $entityManager->getUnitOfWork()->getSingleIdentifierValue($item);
            if (!\is_scalar($id) && !$id instanceof \Stringable) {
                continue;
            }
            $text = null !== $label ? $this->propertyAccessor->getValue($item, $label) : ($item instanceof \Stringable ? (string) $item : (string) $id);
            $labels[(string) $id] = \is_scalar($text) || $text instanceof \Stringable ? (string) $text : (string) $id;
        }

        return $labels;
    }

    /**
     * @return array{EntityManagerInterface, class-string}
     */
    private function target(FilterField $filter): array
    {
        $class = $filter->option('class');
        $entityManager = null !== $class && class_exists($class) ? $this->doctrine->getManagerForClass($class) : null;
        if (null === $class || !class_exists($class) || !$entityManager instanceof EntityManagerInterface) {
            throw new \LogicException(\sprintf('Filter "%s": option "class" must be a Doctrine entity.', $filter->path));
        }

        return [$entityManager, $class];
    }
}

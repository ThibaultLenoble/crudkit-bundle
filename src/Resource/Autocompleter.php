<?php

declare(strict_types=1);

namespace CrudKit\Bundle\Resource;

use Doctrine\ORM\EntityManagerInterface;
use Doctrine\Persistence\ManagerRegistry;

/**
 * Searches the items of a searchable association (ResourceDefinition::autocomplete()) by their
 * label: one parameterized query, identifier and label only, never more than asked.
 */
class Autocompleter
{
    public const int MAX_RESULTS = 20;
    public const int MAX_QUERY_LENGTH = 100;

    public function __construct(
        private readonly ManagerRegistry $doctrine,
        private readonly ItemOwnership $ownership,
    ) {
    }

    /**
     * Items whose label contains the text, by label; "more" when others match too.
     *
     * @param array{class: class-string, label: string} $source
     *
     * @return array{items: list<array{id: string, label: string}>, more: bool}
     */
    public function search(array $source, string $query, int $limit = self::MAX_RESULTS): array
    {
        [$entityManager, $id] = $this->target($source);
        $builder = $entityManager->createQueryBuilder()
            ->select('t.' . $id . ' AS id', 't.' . $source['label'] . ' AS label')
            ->from($source['class'], 't')
            ->orderBy('t.' . $source['label'])
            ->addOrderBy('t.' . $id)
            ->setMaxResults($limit + 1);
        $this->ownership->restrict($builder, 't', $source['class']);

        $query = mb_substr(trim($query), 0, self::MAX_QUERY_LENGTH);
        if ('' !== $query) {
            // "!" escapes the LIKE wildcards typed by the user
            $like = str_replace(['!', '%', '_'], ['!!', '!%', '!_'], mb_strtolower($query));
            $builder->andWhere('LOWER(t.' . $source['label'] . ") LIKE :q ESCAPE '!'")->setParameter('q', '%' . $like . '%');
        }

        /** @var list<array{id: mixed, label: mixed}> $rows */
        $rows = $builder->getQuery()->getArrayResult();
        $items = array_map(static fn (array $row): array => ['id' => self::text($row['id']), 'label' => self::text($row['label'])], \array_slice($rows, 0, $limit));

        return ['items' => $items, 'more' => \count($rows) > $limit];
    }

    /**
     * Identifier and label of an item, for the value shown in a field.
     *
     * @param array{class: class-string, label: string} $source
     *
     * @return array{id: string, label: string}|null
     */
    public function describe(array $source, ?object $item): ?array
    {
        if (null === $item) {
            return null;
        }
        [$entityManager] = $this->target($source);
        $metadata = $entityManager->getClassMetadata($source['class']);

        return [
            'id' => self::text($entityManager->getUnitOfWork()->getSingleIdentifierValue($item)),
            'label' => self::text($metadata->getFieldValue($item, $source['label'])),
        ];
    }

    /**
     * The item of an identifier, or null when it is unknown or malformed.
     *
     * @param array{class: class-string, label: string} $source
     */
    public function find(array $source, string $id): ?object
    {
        if (1 !== preg_match('/^[A-Za-z0-9_-]{1,64}$/', $id)) {
            return null;
        }
        [$entityManager] = $this->target($source);
        try {
            $item = $entityManager->find($source['class'], $id);
        } catch (\Throwable) {
            // An identifier that does not convert to the column type (not a UUID...)
            return null;
        }

        // The item of someone else is as unknown as one that does not exist
        return null !== $item && $this->ownership->canRead($item) ? $item : null;
    }

    /**
     * @param array{class: class-string, label: string} $source
     *
     * @return array{EntityManagerInterface, string}
     */
    private function target(array $source): array
    {
        $entityManager = $this->doctrine->getManagerForClass($source['class']);
        if (!$entityManager instanceof EntityManagerInterface) {
            throw new \LogicException(\sprintf('%s is not a Doctrine ORM entity.', $source['class']));
        }

        return [$entityManager, $entityManager->getClassMetadata($source['class'])->getSingleIdentifierFieldName()];
    }

    private static function text(mixed $value): string
    {
        return \is_scalar($value) || $value instanceof \Stringable ? (string) $value : '';
    }
}

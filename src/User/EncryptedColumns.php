<?php

declare(strict_types=1);

namespace CrudKit\Bundle\User;

use CrudKit\Bundle\Entity\User\AbstractUser;
use Doctrine\DBAL\Platforms\SQLitePlatform;
use Doctrine\DBAL\Types\Type;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Mapping\ClassMetadata;
use Symfony\Component\KeyManagement\Bridge\DoctrineDbal\EncryptedType;
use Symfony\Component\KeyManagement\Exception\LogicException;

/**
 * Rewrites the encrypted columns of every entity, straight in the tables: the users
 * (crud_kit.encryption) and the #[Encrypted] ones of the application. For the commands.
 */
final class EncryptedColumns
{
    private const int BATCH = 500;

    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly EmailIndex $index,
    ) {
    }

    /**
     * @return array<class-string, array{ClassMetadata<object>, array<string, EncryptedType>}> the type of each field, by entity
     *
     * @throws LogicException for an entity whose rows cannot be told apart by one identifier
     */
    public function all(): array
    {
        $all = [];
        foreach ($this->entityManager->getMetadataFactory()->getAllMetadata() as $metadata) {
            $fields = $this->fields($metadata);
            if ([] === $fields) {
                continue;
            }
            if ($metadata->isIdentifierComposite || null === $metadata->getTypeOfField($metadata->getSingleIdentifierFieldName())) {
                throw new LogicException(\sprintf('%s has no simple identifier: encrypt its rows yourself.', $metadata->getName()));
            }
            $all[$metadata->getName()] = [$metadata, $fields];
        }

        return $all;
    }

    /**
     * Gives each value to $rewrite, with its type, and saves what it returns: the bytes to store,
     * and the text to index when it is an address. Null leaves the value as it is.
     *
     * @param ClassMetadata<object>                                                 $metadata
     * @param array<string, EncryptedType>                                          $fields
     * @param \Closure(string, EncryptedType, string): (array{string, string}|null) $rewrite  the bytes stored, their type, and where they are
     *
     * @return int rows changed
     */
    public function rewrite(ClassMetadata $metadata, array $fields, \Closure $rewrite): int
    {
        $connection = $this->entityManager->getConnection();
        $platform = $connection->getDatabasePlatform();
        $quote = $this->entityManager->getConfiguration()->getQuoteStrategy();
        $table = $quote->getTableName($metadata, $platform);
        $id = $quote->getColumnName($metadata->getSingleIdentifierFieldName(), $metadata, $platform);
        $idType = $this->type((string) $metadata->getTypeOfField($metadata->getSingleIdentifierFieldName()));
        $indexed = $this->index->isEnabled() && is_a($metadata->getName(), AbstractUser::class, true);

        $count = 0;
        $last = null;
        do {
            // Locked: a row changed meanwhile by the application would lose that change
            $rows = $connection->transactional(function () use ($connection, $platform, $quote, $table, $id, $idType, $indexed, $metadata, $fields, $rewrite, $last, &$count): array {
                $select = $connection->createQueryBuilder()->select($id)->from($table)->orderBy($id)->setMaxResults(self::BATCH);
                // SQLite has one writer at a time, and no such clause
                if (!$platform instanceof SQLitePlatform) {
                    $select->forUpdate();
                }
                foreach (array_keys($fields) as $field) {
                    $select->addSelect($quote->getColumnName($field, $metadata, $platform));
                }
                if (null !== $last) {
                    $select->where($id . ' > :last')->setParameter('last', $last, $idType->getBindingType());
                }
                /** @var list<non-empty-list<mixed>> $rows the id, then the values in the order of the fields */
                $rows = $select->executeQuery()->fetchAllNumeric();

                foreach ($rows as $row) {
                    $update = $connection->createQueryBuilder()->update($table)->where($id . ' = :id')->setParameter('id', $row[0], $idType->getBindingType());
                    $changed = false;
                    foreach (array_keys($fields) as $position => $field) {
                        $stored = $row[$position + 1] ?? null;
                        $stored = \is_resource($stored) ? stream_get_contents($stored) : $stored;
                        $where = \sprintf('%s.%s of %s', $metadata->getName(), $field, \is_scalar($row[0]) ? $row[0] : '?');
                        $new = \is_string($stored) ? $rewrite($stored, $fields[$field], $where) : null;
                        if (null === $new) {
                            continue;
                        }
                        $changed = true;
                        $update->set($quote->getColumnName($field, $metadata, $platform), ':value_' . $position)
                            ->setParameter('value_' . $position, $new[0], $fields[$field]->getBindingType());
                        if ($indexed && 'email' === $field) {
                            $update->set($quote->getColumnName('emailIndex', $metadata, $platform), ':email_index')->setParameter('email_index', $this->index->of($new[1]));
                        }
                    }
                    if ($changed) {
                        $update->executeStatement();
                        ++$count;
                    }
                }

                return $rows;
            });
            $last = [] === $rows ? null : array_last($rows)[0];
        } while (self::BATCH === \count($rows));

        return $count;
    }

    /**
     * @param ClassMetadata<object> $metadata
     *
     * @return array<string, EncryptedType>
     */
    private function fields(ClassMetadata $metadata): array
    {
        $fields = [];
        if ($metadata->isMappedSuperclass || $metadata->isEmbeddedClass) {
            return $fields;
        }
        foreach ($metadata->fieldMappings as $field => $mapping) {
            $type = $this->type($mapping->type);
            // An inherited column belongs to the table of the parent entity
            if ($type instanceof EncryptedType && null === $mapping->inherited) {
                $fields[$field] = $type;
            }
        }

        return $fields;
    }

    private function type(string $name): Type
    {
        return $this->entityManager->getConnection()->getConfiguration()->getTypeProvider()->get($name);
    }
}

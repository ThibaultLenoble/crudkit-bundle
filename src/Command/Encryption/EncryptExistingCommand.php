<?php

declare(strict_types=1);

namespace CrudKit\Bundle\Command\Encryption;

use CrudKit\Bundle\Entity\User\AbstractUser;
use CrudKit\Bundle\User\EmailIndex;
use Doctrine\DBAL\Types\ConversionException;
use Doctrine\DBAL\Types\Type;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Mapping\ClassMetadata;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\KeyManagement\Bridge\DoctrineDbal\EncryptedType;
use Symfony\Component\KeyManagement\Envelope;
use Symfony\Component\KeyManagement\Exception\InvalidArgumentException;

/**
 * Encrypts what was stored before a column was: a migration changes the column, not its values.
 * Covers the users and every #[Encrypted] text column of the application. Can be run again:
 * values already encrypted are left as they are.
 */
#[AsCommand(name: 'core:encryption:encrypt-existing', description: 'Encrypt the values stored before their column was encrypted')]
final class EncryptExistingCommand
{
    private const int BATCH = 500;

    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly EmailIndex $index,
    ) {
    }

    public function __invoke(SymfonyStyle $io): int
    {
        foreach ($this->entityManager->getMetadataFactory()->getAllMetadata() as $metadata) {
            $fields = $this->encryptedFields($metadata);
            if ([] === $fields) {
                continue;
            }
            $id = $metadata->isIdentifierComposite ? null : $metadata->getTypeOfField($metadata->getSingleIdentifierFieldName());
            if (null === $id) {
                $io->error(\sprintf('%s has no simple identifier: encrypt its rows yourself.', $metadata->getName()));

                return Command::FAILURE;
            }

            try {
                $io->writeln(\sprintf('%s: %d row(s) encrypted.', $metadata->getName(), $this->encrypt($metadata, $fields, $this->type($id))));
            } catch (ConversionException) {
                $io->error(\sprintf('%s has an encrypted column that is not text: encrypt its rows yourself.', $metadata->getName()));

                return Command::FAILURE;
            }
        }
        $io->success('Done. Backups made before this still hold the values in clear.');

        return Command::SUCCESS;
    }

    /**
     * @param ClassMetadata<object> $metadata
     *
     * @return array<string, EncryptedType> by field
     */
    private function encryptedFields(ClassMetadata $metadata): array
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

    /**
     * @param ClassMetadata<object>        $metadata
     * @param array<string, EncryptedType> $fields
     */
    private function encrypt(ClassMetadata $metadata, array $fields, Type $idType): int
    {
        $connection = $this->entityManager->getConnection();
        $platform = $connection->getDatabasePlatform();
        $quote = $this->entityManager->getConfiguration()->getQuoteStrategy();
        $table = $quote->getTableName($metadata, $platform);
        $id = $quote->getColumnName($metadata->getSingleIdentifierFieldName(), $metadata, $platform);
        $indexed = $this->index->isEnabled() && is_a($metadata->getName(), AbstractUser::class, true);

        $count = 0;
        $last = null;
        do {
            $select = $connection->createQueryBuilder()->select($id)->from($table)->orderBy($id)->setMaxResults(self::BATCH);
            foreach (array_keys($fields) as $field) {
                $select->addSelect($quote->getColumnName($field, $metadata, $platform));
            }
            if (null !== $last) {
                $select->where($id . ' > :last')->setParameter('last', $last, $idType->getBindingType());
            }
            /** @var list<non-empty-list<mixed>> $rows the id, then the values in the order of the fields */
            $rows = $select->executeQuery()->fetchAllNumeric();

            $connection->transactional(function () use ($rows, $fields, $metadata, $platform, $quote, $table, $id, $idType, $indexed, $connection, &$count): void {
                foreach ($rows as $row) {
                    $update = $connection->createQueryBuilder()->update($table)->where($id . ' = :id')->setParameter('id', $row[0], $idType->getBindingType());
                    $changed = false;
                    foreach (array_keys($fields) as $position => $field) {
                        $plain = self::plain($row[$position + 1] ?? null);
                        if (null === $plain) {
                            continue;
                        }
                        $changed = true;
                        $update->set($quote->getColumnName($field, $metadata, $platform), ':value_' . $position)
                            ->setParameter('value_' . $position, $fields[$field]->convertToDatabaseValue($plain, $platform), $fields[$field]->getBindingType());
                        if ($indexed && 'email' === $field) {
                            $update->set($quote->getColumnName('emailIndex', $metadata, $platform), ':email_index')->setParameter('email_index', $this->index->of($plain));
                        }
                    }
                    if ($changed) {
                        $update->executeStatement();
                        ++$count;
                    }
                }
            });
            $last = [] === $rows ? null : array_last($rows)[0];
        } while (self::BATCH === \count($rows));

        return $count;
    }

    private function type(string $name): Type
    {
        return $this->entityManager->getConnection()->getConfiguration()->getTypeProvider()->get($name);
    }

    /**
     * The value when it is still in clear, null when there is nothing to encrypt.
     */
    private static function plain(mixed $value): ?string
    {
        $value = \is_resource($value) ? stream_get_contents($value) : $value;
        if (!\is_string($value)) {
            return null;
        }

        try {
            Envelope::fromBytes($value);
        } catch (InvalidArgumentException) {
            return $value;
        }

        return null;
    }
}

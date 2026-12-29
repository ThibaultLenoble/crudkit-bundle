<?php

declare(strict_types=1);

namespace CrudKit\Bundle\Command\Encryption;

use CrudKit\Bundle\User\EncryptedColumns;
use Doctrine\DBAL\Types\ConversionException;
use Doctrine\ORM\EntityManagerInterface;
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
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly EncryptedColumns $columns,
    ) {
    }

    public function __invoke(SymfonyStyle $io): int
    {
        $platform = $this->entityManager->getConnection()->getDatabasePlatform();
        $encrypt = static fn (string $stored, EncryptedType $type): ?array => self::isEncrypted($stored) ? null : [(string) $type->convertToDatabaseValue($stored, $platform), $stored];

        try {
            foreach ($this->columns->all() as $entity => [$metadata, $fields]) {
                $count = $this->columns->rewrite($metadata, $fields, $encrypt);
                $io->writeln(\sprintf('%s: %d row(s) encrypted.', $entity, $count));
            }
        } catch (\LogicException $exception) {
            $io->error($exception->getMessage());

            return Command::FAILURE;
        } catch (ConversionException $exception) {
            $io->error('An encrypted column is not text: encrypt its rows yourself. ' . $exception->getMessage());

            return Command::FAILURE;
        }
        $io->success('Done. Backups made before this still hold the values in clear.');

        return Command::SUCCESS;
    }

    private static function isEncrypted(string $stored): bool
    {
        try {
            Envelope::fromBytes($stored);
        } catch (InvalidArgumentException) {
            return false;
        }

        return true;
    }
}

<?php

declare(strict_types=1);

namespace CrudKit\Bundle\Command\Audit;

use CrudKit\Bundle\Entity\Audit\AuditEntry;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Attribute\Option;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Deletes the lines of the activity log older than a number of days. Meant for a daily cron:
 * keep what the application needs, and no more (personal data).
 */
#[AsCommand(name: 'core:audit:purge', description: 'Delete the activity log lines older than a number of days')]
final class PurgeAuditCommand
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
    ) {
    }

    public function __invoke(
        SymfonyStyle $io,
        #[Option(description: 'Age in days of the oldest lines kept')]
        int $olderThan = 365,
    ): int {
        if ($olderThan < 1 || $olderThan > 36500) {
            $io->error('The age must be between 1 and 36500 days.');

            return Command::INVALID;
        }

        $deleted = $this->entityManager->createQueryBuilder()
            ->delete(AuditEntry::class, 'entry')
            ->where('entry.occurredAt < :limit')
            ->setParameter('limit', new \DateTimeImmutable(\sprintf('-%d days', $olderThan)), Types::DATETIME_IMMUTABLE)
            ->getQuery()
            ->execute();

        $io->success(\sprintf('%d line(s) deleted.', \is_int($deleted) ? $deleted : 0));

        return Command::SUCCESS;
    }
}

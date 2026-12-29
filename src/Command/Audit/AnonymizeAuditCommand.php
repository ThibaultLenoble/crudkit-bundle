<?php

declare(strict_types=1);

namespace CrudKit\Bundle\Command\Audit;

use CrudKit\Bundle\Entity\Audit\AuditEntry;
use CrudKit\Bundle\Entity\User\AbstractUser;
use CrudKit\Bundle\User\UserLookup;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Attribute\Option;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\Uid\Uuid;

/**
 * The lines written before crud_kit.encryption hold addresses, IPs, labels and old values. Who did
 * what, on which item and when, stays: the author becomes an id.
 */
#[AsCommand(name: 'core:audit:anonymize', description: 'Remove the personal data from the activity log, for good')]
final class AnonymizeAuditCommand
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly UserLookup $lookup,
    ) {
    }

    public function __invoke(
        SymfonyStyle $io,
        #[Option(description: 'Do not ask for a confirmation')]
        bool $force = false,
    ): int {
        if (!$force && !$io->confirm('The IPs, labels and changed values of every line will be lost. Continue?', false)) {
            $io->warning('Nothing was changed.');

            return Command::INVALID;
        }

        $this->entityManager->wrapInTransaction(function (): void {
            foreach (['actor', 'actingAs'] as $field) {
                $this->replacePeople($field);
            }
            $this->entityManager->createQuery('UPDATE ' . AuditEntry::class . ' e SET e.ip = NULL, e.entityLabel = NULL, e.changes = NULL')->execute();
        });
        $io->success('The activity log no longer holds personal data.');

        return Command::SUCCESS;
    }

    private function replacePeople(string $field): void
    {
        /** @var list<string> $people */
        $people = $this->entityManager->createQuery(\sprintf('SELECT DISTINCT e.%1$s FROM %2$s e WHERE e.%1$s IS NOT NULL', $field, AuditEntry::class))->getSingleColumnResult();
        foreach ($people as $person) {
            if (Uuid::isValid($person)) {
                continue;
            }
            $user = $this->lookup->byEmail($person);
            $this->entityManager->createQuery(\sprintf('UPDATE %2$s e SET e.%1$s = :id WHERE e.%1$s = :person', $field, AuditEntry::class))
                ->setParameter('id', $user instanceof AbstractUser ? $user->getId()->toRfc4122() : null)
                ->setParameter('person', $person)
                ->execute();
        }
    }
}

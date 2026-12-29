<?php

declare(strict_types=1);

namespace CrudKit\Bundle\Command\User;

use CrudKit\Bundle\Entity\Api\ApiToken;
use CrudKit\Bundle\Entity\User\AbstractUser;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Attribute\Option;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\PasswordHasher\Hasher\PasswordHasherFactoryInterface;

/**
 * Logs everybody out, everywhere: after an intrusion (docs/incident.md).
 */
#[AsCommand(name: 'core:user:close-sessions', description: 'End every session, API token and reset link, of everybody')]
final class CloseSessionsCommand
{
    /**
     * @param class-string<AbstractUser> $userClass
     */
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly PasswordHasherFactoryInterface $hashers,
        #[Autowire(param: 'crud_kit.user_class')]
        private readonly string $userClass,
    ) {
    }

    public function __invoke(
        SymfonyStyle $io,
        #[Option(description: 'Also forget every password and two-factor secret: each person chooses new ones from an e-mail')]
        bool $forgetCredentials = false,
        #[Option(description: 'Do not ask for a confirmation')]
        bool $force = false,
    ): int {
        $question = $forgetCredentials
            ? 'Everybody is logged out, and needs an e-mail to choose a new password. Two-factor authentication is turned off. Continue?'
            : 'Everybody is logged out, and every API token stops working. Continue?';
        if (!$force && !$io->confirm($question, false)) {
            $io->warning('Nothing was changed.');

            return Command::INVALID;
        }

        $count = $this->entityManager->wrapInTransaction(function () use ($forgetCredentials): int {
            $this->entityManager->createQuery('DELETE ' . ApiToken::class . ' t')->execute();
            $update = $this->entityManager->createQueryBuilder()
                ->update($this->userClass, 'u')
                ->set('u.sessionStamp', ':stamp')->setParameter('stamp', bin2hex(random_bytes(16)))
                ->set('u.passwordResetHash', 'NULL')
                ->set('u.passwordResetExpiresAt', 'NULL');
            if ($forgetCredentials) {
                // A real hash, of a password nobody has: a login fails as fast as with any other
                $update->set('u.password', ':password')->setParameter('password', $this->hashers->getPasswordHasher($this->userClass)->hash(bin2hex(random_bytes(32))))
                    ->set('u.totpSecret', 'NULL')
                    ->set('u.backupCodeHashes', ':codes')->setParameter('codes', '[]');
            }
            $updated = $update->getQuery()->execute();

            return \is_int($updated) ? $updated : 0;
        });
        $io->success(\sprintf('%d account(s) logged out%s.', $count, $forgetCredentials ? ', without a password' : ''));

        return Command::SUCCESS;
    }
}

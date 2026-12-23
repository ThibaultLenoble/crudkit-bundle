<?php

declare(strict_types=1);

namespace Tlenoble\CoreBundle\Command\Api;

use Symfony\Component\Console\Attribute\Argument;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Attribute\Option;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\Security\Core\Exception\UserNotFoundException;
use Tlenoble\CoreBundle\Api\ApiTokenManager;
use Tlenoble\CoreBundle\Security\User\UserProvider;

#[AsCommand(name: 'core:api-token:create', description: 'Create a personal API token (shown once)')]
final readonly class CreateApiTokenCommand
{
    public function __construct(
        private UserProvider $users,
        private ApiTokenManager $tokens,
    ) {
    }

    public function __invoke(
        SymfonyStyle $io,
        #[Argument(description: 'E-mail of the user the token acts as')]
        string $email,
        #[Option(description: 'What the token is for, e.g. "ERP sync"')]
        string $name = 'API token',
        #[Option(description: 'Lifetime in days (0: no expiry)')]
        int $days = 90,
    ): int {
        if ($days < 0 || $days > 3650) {
            $io->error('Lifetime must be between 0 and 3650 days.');

            return Command::INVALID;
        }

        try {
            $user = $this->users->loadUserByIdentifier($email);
        } catch (UserNotFoundException) {
            $io->error('No user with this e-mail.');

            return Command::FAILURE;
        }

        $expiresAt = 0 === $days ? null : new \DateTimeImmutable(\sprintf('+%d days', $days));
        [, $plain] = $this->tokens->create($user, $name, $expiresAt);

        $io->success('Token created. Copy it now: it is not stored and will not be shown again.');
        $io->writeln($plain);

        return Command::SUCCESS;
    }
}

<?php

declare(strict_types=1);

namespace Tlenoble\CoreBundle\Command\User;

use Symfony\Component\Console\Attribute\Argument;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Attribute\Option;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;
use Tlenoble\CoreBundle\Entity\User\AbstractUser;
use Tlenoble\CoreBundle\User\InvalidUserException;
use Tlenoble\CoreBundle\User\UserManager;

/**
 * The password is asked interactively (hidden) or read from STDIN with --password-stdin:
 * never as an argument, which would leave it in the shell history and the process list.
 */
#[AsCommand(name: 'core:user:create', description: 'Create a user')]
final readonly class CreateUserCommand
{
    public function __construct(
        private UserManager $userManager,
    ) {
    }

    /**
     * @param list<string> $role
     */
    public function __invoke(
        SymfonyStyle $io,
        #[Argument(description: 'E-mail address, used to log in')]
        string $email,
        #[Option(description: 'Role to grant (repeatable), e.g. ROLE_ADMIN')]
        array $role = [],
        #[Option(description: 'Read the password from the first line of STDIN')]
        bool $passwordStdin = false,
        #[Option(description: 'Interface language, e.g. fr (the application default when omitted)')]
        ?string $locale = null,
    ): int {
        foreach ($role as $name) {
            if (1 !== preg_match(AbstractUser::ROLE_PATTERN, $name)) {
                $io->error(\sprintf('Invalid role "%s": expected ROLE_ followed by uppercase letters, digits or underscores.', $name));

                return Command::INVALID;
            }
        }

        $password = $passwordStdin ? $this->readStdin() : $io->askHidden('Password (12 characters minimum)');
        if (!\is_string($password) || '' === $password) {
            $io->error('A password is required.');

            return Command::INVALID;
        }

        try {
            $user = $this->userManager->create($email, $password, $role, $locale);
        } catch (InvalidUserException $exception) {
            $io->error($exception->getMessage());

            return Command::FAILURE;
        }

        $io->success(\sprintf('User %s created with roles %s.', $user->getUserIdentifier(), implode(', ', $user->getRoles())));

        return Command::SUCCESS;
    }

    private function readStdin(): ?string
    {
        $line = fgets(\STDIN);

        return false === $line ? null : rtrim($line, "\r\n");
    }
}

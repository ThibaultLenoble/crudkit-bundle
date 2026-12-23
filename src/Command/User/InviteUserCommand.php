<?php

declare(strict_types=1);

namespace CrudKit\Bundle\Command\User;

use CrudKit\Bundle\Entity\User\AbstractUser;
use CrudKit\Bundle\User\InvalidUserException;
use CrudKit\Bundle\User\UserInvitation;
use CrudKit\Bundle\User\UserManager;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Attribute\Argument;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Attribute\Option;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Creates a user without a password and e-mails the link to choose it. The link needs the
 * absolute URL of the site: router.request_context (default_uri) from the console.
 */
#[AsCommand(name: 'core:user:invite', description: 'Invite a user: the person chooses the password')]
final class InviteUserCommand
{
    public function __construct(
        private readonly UserManager $userManager,
        private readonly UserInvitation $invitation,
        private readonly EntityManagerInterface $entityManager,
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
        #[Option(description: 'Interface language, e.g. fr (the application default when omitted)')]
        ?string $locale = null,
    ): int {
        if (!$this->invitation->isEnabled()) {
            $io->error('Invitations need crud_kit.password_reset (enabled, with from_email).');

            return Command::FAILURE;
        }
        foreach ($role as $name) {
            if (1 !== preg_match(AbstractUser::ROLE_PATTERN, $name)) {
                $io->error(\sprintf('Invalid role "%s": expected ROLE_ followed by uppercase letters, digits or underscores.', $name));

                return Command::INVALID;
            }
        }

        try {
            $user = $this->userManager->prepare($email, $role, $locale);
        } catch (InvalidUserException $exception) {
            $io->error($exception->getMessage());

            return Command::FAILURE;
        }
        $this->entityManager->persist($user);
        $this->entityManager->flush();
        $this->invitation->send($user);

        $io->success(\sprintf('Invitation sent to %s.', $user->getUserIdentifier()));

        return Command::SUCCESS;
    }
}

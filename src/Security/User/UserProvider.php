<?php

declare(strict_types=1);

namespace CrudKit\Bundle\Security\User;

use CrudKit\Bundle\Entity\User\AbstractUser;
use CrudKit\Bundle\User\UserLookup;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Security\Core\Exception\UnsupportedUserException;
use Symfony\Component\Security\Core\Exception\UserNotFoundException;
use Symfony\Component\Security\Core\User\PasswordAuthenticatedUserInterface;
use Symfony\Component\Security\Core\User\PasswordUpgraderInterface;
use Symfony\Component\Security\Core\User\UserInterface;
use Symfony\Component\Security\Core\User\UserProviderInterface;
use Symfony\Component\Uid\Uuid;

/**
 * Security user provider of the core (`providers: {core: {id: CrudKit\Bundle\Security\User\UserProvider}}`).
 * Rehashes passwords on login when the hasher settings got stronger.
 *
 * @implements UserProviderInterface<AbstractUser>
 */
final class UserProvider implements UserProviderInterface, PasswordUpgraderInterface
{
    /**
     * @param class-string<AbstractUser> $userClass
     */
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly UserLookup $lookup,
        private readonly string $userClass,
    ) {
    }

    public function loadUserByIdentifier(string $identifier): AbstractUser
    {
        // What a person types is an address, what Symfony keeps is the id (getUserIdentifier())
        $user = Uuid::isValid($identifier) ? $this->entityManager->find($this->userClass, $identifier) : $this->lookup->byEmail($identifier);
        if (!$user instanceof AbstractUser) {
            $exception = new UserNotFoundException();
            $exception->setUserIdentifier($identifier);

            throw $exception;
        }

        return $user;
    }

    public function refreshUser(UserInterface $user): AbstractUser
    {
        if (!$user instanceof AbstractUser) {
            throw new UnsupportedUserException(\sprintf('Instances of "%s" are not supported.', $user::class));
        }

        $refreshed = $this->entityManager->find($this->userClass, $user->getId());
        if (!$refreshed instanceof AbstractUser) {
            $exception = new UserNotFoundException();
            $exception->setUserIdentifier($user->getUserIdentifier());

            throw $exception;
        }

        return $refreshed;
    }

    public function supportsClass(string $class): bool
    {
        return is_a($class, $this->userClass, true);
    }

    public function upgradePassword(PasswordAuthenticatedUserInterface $user, string $newHashedPassword): void
    {
        if (!$user instanceof AbstractUser) {
            return;
        }

        $user->setPassword($newHashedPassword);
        $this->entityManager->flush();
    }
}

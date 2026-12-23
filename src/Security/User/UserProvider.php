<?php

declare(strict_types=1);

namespace Tlenoble\CoreBundle\Security\User;

use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Security\Core\Exception\UnsupportedUserException;
use Symfony\Component\Security\Core\Exception\UserNotFoundException;
use Symfony\Component\Security\Core\User\PasswordAuthenticatedUserInterface;
use Symfony\Component\Security\Core\User\PasswordUpgraderInterface;
use Symfony\Component\Security\Core\User\UserInterface;
use Symfony\Component\Security\Core\User\UserProviderInterface;
use Tlenoble\CoreBundle\Entity\User\AbstractUser;

/**
 * Security user provider of the core (`providers: {core: {id: Tlenoble\CoreBundle\Security\User\UserProvider}}`).
 * Rehashes passwords on login when the hasher settings got stronger.
 *
 * @implements UserProviderInterface<AbstractUser>
 */
final readonly class UserProvider implements UserProviderInterface, PasswordUpgraderInterface
{
    /**
     * @param class-string<AbstractUser> $userClass
     */
    public function __construct(
        private EntityManagerInterface $entityManager,
        private string $userClass,
    ) {
    }

    public function loadUserByIdentifier(string $identifier): AbstractUser
    {
        $user = $this->entityManager->getRepository($this->userClass)->findOneBy(['email' => mb_strtolower(trim($identifier))]);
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

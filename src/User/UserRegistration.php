<?php

declare(strict_types=1);

namespace CrudKit\Bundle\User;

use CrudKit\Bundle\Entity\User\AbstractUser;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Sign-up of a visitor: an account without any role, opened by the link sent to its address. The
 * password is chosen there, so an address nobody proved to own never gets a usable account, and
 * the answer is the same when the address already has one (its owner gets a reset link).
 */
final class UserRegistration
{
    /**
     * @param class-string<AbstractUser> $userClass
     */
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly UserManager $users,
        private readonly UserInvitation $invitation,
        private readonly PasswordResetMailer $resetMailer,
        #[Autowire(param: 'crud_kit.user_class')]
        private readonly string $userClass,
    ) {
    }

    /**
     * @throws InvalidUserException for a malformed address or locale, never for a taken address
     */
    public function register(string $email, ?string $locale, string $ip): void
    {
        $known = null !== $this->entityManager->getRepository($this->userClass)->findOneBy(['email' => mb_strtolower(trim($email))]);
        $user = $known ? null : $this->users->prepare($email, [], $locale);
        if (!$this->resetMailer->allows($email, $ip)) {
            return;
        }
        if (!$user instanceof AbstractUser) {
            $this->resetMailer->send($email);

            return;
        }

        $this->entityManager->persist($user);
        $this->entityManager->flush();
        $this->invitation->send($user, true);
    }
}

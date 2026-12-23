<?php

declare(strict_types=1);

namespace Tlenoble\CoreBundle\User;

use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;
use Tlenoble\CoreBundle\Entity\User\AbstractUser;

/**
 * Single-use reset tokens: 256 random bits sent by e-mail, only their SHA-256 stored (a
 * database leak gives no usable link), valid for a limited time, cleared once used or when
 * the password changes.
 */
final readonly class PasswordResetManager
{
    private const string TOKEN_PATTERN = '/^[A-Za-z0-9_-]{43}$/';

    /**
     * @param class-string<AbstractUser> $userClass
     */
    public function __construct(
        private EntityManagerInterface $entityManager,
        private UserManager $userManager,
        private ClockInterface $clock,
        private string $userClass,
        private int $lifetime,
    ) {
    }

    /**
     * @return array{AbstractUser, string}|null the user and the plain token, null for an unknown or disabled account
     */
    public function request(string $email): ?array
    {
        $user = $this->entityManager->getRepository($this->userClass)->findOneBy(['email' => mb_strtolower(trim($email))]);
        if (!$user instanceof AbstractUser || !$user->isEnabled()) {
            return null;
        }

        $token = rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');
        $user->startPasswordReset(self::hash($token), $this->clock->now()->modify(\sprintf('+%d seconds', $this->lifetime)));
        $this->entityManager->flush();

        return [$user, $token];
    }

    public function findUser(#[\SensitiveParameter] string $token): ?AbstractUser
    {
        if (1 !== preg_match(self::TOKEN_PATTERN, $token)) {
            return null;
        }

        $user = $this->entityManager->getRepository($this->userClass)->findOneBy(['passwordResetHash' => self::hash($token)]);

        return $user instanceof AbstractUser && $user->isEnabled() && $user->isPasswordResetPending($this->clock->now()) ? $user : null;
    }

    /**
     * @throws InvalidUserException
     */
    public function reset(AbstractUser $user, #[\SensitiveParameter] string $plainPassword): void
    {
        $this->userManager->changePassword($user, $plainPassword);
    }

    public function lifetime(): int
    {
        return $this->lifetime;
    }

    private static function hash(string $token): string
    {
        return hash('sha256', $token);
    }
}

<?php

declare(strict_types=1);

namespace CrudKit\Bundle\User;

use CrudKit\Bundle\Entity\User\AbstractUser;
use Symfony\Component\DependencyInjection\Attribute\Target;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;

/**
 * Asks again who is there before a change that opens or closes an account. A session left open or
 * a stolen token must not serve to guess the password or a code: as few attempts as at login.
 */
final class IdentityCheck
{
    public function __construct(
        private readonly UserPasswordHasherInterface $passwordHasher,
        #[Target('crud_kit_login.limiter')]
        private readonly RateLimiterFactoryInterface $passwordLimiter,
        #[Target('crud_kit_two_factor.limiter')]
        private readonly RateLimiterFactoryInterface $codeLimiter,
    ) {
    }

    /**
     * Whether this is the password of the user, null once there were too many attempts.
     */
    public function password(AbstractUser $user, #[\SensitiveParameter] string $password): ?bool
    {
        $limiter = $this->passwordLimiter->create('account-' . $user->getId()->toRfc4122());
        if (!$limiter->consume()->isAccepted()) {
            return null;
        }
        if (!$this->passwordHasher->isPasswordValid($user, $password)) {
            return false;
        }
        $limiter->reset();

        return true;
    }

    /**
     * Counts a code about to be checked, false once there were too many.
     */
    public function allowsCode(AbstractUser $user): bool
    {
        return $this->codeLimiter->create('account-' . $user->getId()->toRfc4122())->consume()->isAccepted();
    }
}

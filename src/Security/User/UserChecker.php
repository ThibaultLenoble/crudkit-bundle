<?php

declare(strict_types=1);

namespace Tlenoble\CoreBundle\Security\User;

use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Exception\CustomUserMessageAccountStatusException;
use Symfony\Component\Security\Core\User\UserCheckerInterface;
use Symfony\Component\Security\Core\User\UserInterface;
use Tlenoble\CoreBundle\Entity\User\AbstractUser;

/**
 * Firewall user checker (`user_checker: Tlenoble\CoreBundle\Security\User\UserChecker`): a disabled
 * account cannot log in. Open sessions end through AbstractUser::isEqualTo().
 */
final class UserChecker implements UserCheckerInterface
{
    public function checkPreAuth(UserInterface $user): void
    {
        $this->assertEnabled($user);
    }

    public function checkPostAuth(UserInterface $user, ?TokenInterface $token = null): void
    {
        $this->assertEnabled($user);
    }

    private function assertEnabled(UserInterface $user): void
    {
        if ($user instanceof AbstractUser && !$user->isEnabled()) {
            // Same wording as a wrong password: the login form must not reveal which accounts exist
            throw new CustomUserMessageAccountStatusException('Invalid credentials.');
        }
    }
}

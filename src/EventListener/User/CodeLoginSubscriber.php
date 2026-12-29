<?php

declare(strict_types=1);

namespace CrudKit\Bundle\EventListener\User;

use CrudKit\Bundle\Entity\User\AbstractUser;
use CrudKit\Bundle\User\TwoFactorManager;
use Scheb\TwoFactorBundle\Security\Http\Authenticator\TwoFactorAuthenticator;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\Security\Http\Authenticator\Passport\Badge\PasswordUpgradeBadge;
use Symfony\Component\Security\Http\Authenticator\Passport\Credentials\PasswordCredentials;
use Symfony\Component\Security\Http\Event\AuthenticationTokenCreatedEvent;
use Symfony\Component\Security\Http\Event\CheckPassportEvent;

/**
 * Login form: an account with two-factor authentication may type a code in place of the password
 * (unless crud_kit.two_factor.require_password). The password still works, and leads to the code
 * form: neither the page nor its errors tell which accounts have two-factor authentication.
 */
final class CodeLoginSubscriber
{
    private const string ATTRIBUTE = 'crud_kit_code_login';

    public function __construct(
        private readonly TwoFactorManager $twoFactor,
    ) {
    }

    /**
     * After the throttling, the CSRF token and the user checker; before the password is checked.
     */
    #[AsEventListener(priority: 10)]
    public function onCheckPassport(CheckPassportEvent $event): void
    {
        $passport = $event->getPassport();
        $credentials = $passport->getBadge(PasswordCredentials::class);
        if (!$credentials instanceof PasswordCredentials || $credentials->isResolved()) {
            return;
        }
        $user = $passport->getUser();
        if (!$user instanceof AbstractUser || !$this->twoFactor->verifyAlone($user, $credentials->getPassword())) {
            return;
        }

        $credentials->markResolved();
        // Or the code would be hashed and saved as the new password when the hash is outdated
        $passport->addBadge(new PasswordUpgradeBadge(''));
        $passport->setAttribute(self::ATTRIBUTE, true);
    }

    /**
     * Before SchebTwoFactorBundle asks for the code that was just given.
     */
    #[AsEventListener(priority: 10)]
    public function onTokenCreated(AuthenticationTokenCreatedEvent $event): void
    {
        if (true === $event->getPassport()->getAttribute(self::ATTRIBUTE)) {
            $event->getAuthenticatedToken()->setAttribute(TwoFactorAuthenticator::FLAG_2FA_COMPLETE, true);
        }
    }
}

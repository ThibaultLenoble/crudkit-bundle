<?php

declare(strict_types=1);

namespace CrudKit\Bundle\EventListener\Audit;

use CrudKit\Bundle\Audit\AuditAction;
use CrudKit\Bundle\Audit\AuditLogger;
use CrudKit\Bundle\Audit\AuditRecord;
use CrudKit\Bundle\Entity\User\AbstractUser;
use Scheb\TwoFactorBundle\Security\Authentication\Token\TwoFactorTokenInterface;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;
use Symfony\Component\Security\Core\User\UserInterface;
use Symfony\Component\Security\Http\Authenticator\AuthenticatorInterface;
use Symfony\Component\Security\Http\Authenticator\InteractiveAuthenticatorInterface;
use Symfony\Component\Security\Http\Authenticator\Passport\Badge\UserBadge;
use Symfony\Component\Security\Http\Authenticator\Passport\Passport;
use Symfony\Component\Security\Http\Event\LoginFailureEvent;
use Symfony\Component\Security\Http\Event\LoginSuccessEvent;

/**
 * Logins in the activity log: those a person makes (login form, two-factor step), not the
 * API calls or the "remember me" cookie. With two-factor authentication, the login counts once
 * the code is accepted; a wrong password or code is a failure, with the identifier typed.
 */
final class LoginAuditSubscriber
{
    public function __construct(
        private readonly AuditLogger $logger,
        private readonly TokenStorageInterface $tokenStorage,
    ) {
    }

    #[AsEventListener]
    public function onLoginSuccess(LoginSuccessEvent $event): void
    {
        if (!self::isInteractive($event->getAuthenticator()) || $event->getAuthenticatedToken() instanceof TwoFactorTokenInterface) {
            return;
        }

        $this->logger->log(new AuditRecord(AuditAction::Login, actor: self::person($event->getUser())));
    }

    #[AsEventListener]
    public function onLoginFailure(LoginFailureEvent $event): void
    {
        if (!self::isInteractive($event->getAuthenticator())) {
            return;
        }

        // A wrong two-factor code: the password was right, the token holds the user
        $token = $this->tokenStorage->getToken();
        $passport = $event->getPassport();
        $badge = $passport instanceof Passport && $passport->hasBadge(UserBadge::class) ? $passport->getBadge(UserBadge::class) : null;
        $identifier = match (true) {
            $token instanceof TwoFactorTokenInterface => self::person($token->getUser()),
            $badge instanceof UserBadge => $badge->getUserIdentifier(),
            default => null,
        };

        $this->logger->log(new AuditRecord(AuditAction::LoginFailure, actor: $identifier ?? ''));
    }

    private static function person(?UserInterface $user): AbstractUser|string|null
    {
        return $user instanceof AbstractUser ? $user : $user?->getUserIdentifier();
    }

    private static function isInteractive(AuthenticatorInterface $authenticator): bool
    {
        return $authenticator instanceof InteractiveAuthenticatorInterface && $authenticator->isInteractive();
    }
}

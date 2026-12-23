<?php

declare(strict_types=1);

namespace Tlenoble\CoreBundle\EventListener\User;

use Scheb\TwoFactorBundle\Security\TwoFactor\Event\TwoFactorAuthenticationEvent;
use Scheb\TwoFactorBundle\Security\TwoFactor\Event\TwoFactorAuthenticationEvents;
use Symfony\Component\DependencyInjection\Attribute\Target;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;
use Symfony\Component\Security\Core\Exception\TooManyLoginAttemptsAuthenticationException;

/**
 * A 6-digit code is 1 in a million: without a limit it falls to brute force. 5 attempts per
 * user and 15 minutes, counted before the code is checked.
 */
final readonly class TwoFactorThrottleSubscriber implements EventSubscriberInterface
{
    public function __construct(
        #[Target('tlenoble_core_two_factor.limiter')]
        private RateLimiterFactoryInterface $limiter,
    ) {
    }

    public static function getSubscribedEvents(): array
    {
        return [
            TwoFactorAuthenticationEvents::ATTEMPT => 'onAttempt',
            TwoFactorAuthenticationEvents::COMPLETE => 'onComplete',
        ];
    }

    public function onAttempt(TwoFactorAuthenticationEvent $event): void
    {
        $limit = $this->limiter->create($event->getToken()->getUserIdentifier())->consume();
        if (!$limit->isAccepted()) {
            throw new TooManyLoginAttemptsAuthenticationException();
        }
    }

    public function onComplete(TwoFactorAuthenticationEvent $event): void
    {
        $this->limiter->create($event->getToken()->getUserIdentifier())->reset();
    }
}

<?php

declare(strict_types=1);

namespace CrudKit\Bundle\EventListener\User;

use CrudKit\Bundle\Entity\User\AbstractUser;
use CrudKit\Bundle\Security\Api\ApiTokenHandler;
use CrudKit\Bundle\User\ImpersonationManager;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Event\ControllerEvent;
use Symfony\Component\HttpKernel\Event\ExceptionEvent;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;
use Symfony\Component\Security\Core\Authentication\Token\SwitchUserToken;
use Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken;
use Symfony\Component\Security\Core\Exception\BadCredentialsException;
use Symfony\Component\Security\Http\Authenticator\Passport\Badge\UserBadge;
use Symfony\Component\Security\Http\Event\AuthenticationTokenCreatedEvent;
use Symfony\Component\Security\Http\Event\CheckRefreshedUserEvent;
use Twig\Environment;

/**
 * Keeps an impersonation within its bounds: it ends as soon as its rules are no longer met, and
 * never reaches what secures the account (password, two-factor authentication, tokens, sessions).
 */
final class ImpersonationSubscriber
{
    /** Calls on the account that stay open: reading it, and ending the impersonation */
    private const array OPEN_ROUTES = ['core_api_account', 'core_api_account_logout'];

    public function __construct(
        private readonly ImpersonationManager $manager,
        private readonly TokenStorageInterface $tokenStorage,
        private readonly Environment $twig,
        #[Autowire(param: 'crud_kit.impersonation.enabled')]
        private readonly bool $enabled,
    ) {
    }

    /**
     * Back-office, on each request: the user was reloaded, and the real person before them.
     */
    #[AsEventListener]
    public function onUserRefreshed(CheckRefreshedUserEvent $event): void
    {
        $token = $event->getToken();
        $user = $event->getRefreshedUser();
        if ($token instanceof SwitchUserToken && (!$this->enabled || !$user instanceof AbstractUser || !$this->manager->isAllowed($token->getOriginalToken(), $user))) {
            $event->setUserChanged(true);
        }
    }

    /**
     * API, on each call: the token of an impersonation becomes a SwitchUserToken.
     */
    #[AsEventListener]
    public function onTokenCreated(AuthenticationTokenCreatedEvent $event): void
    {
        $badge = $event->getPassport()->getBadge(UserBadge::class);
        $impersonator = $badge instanceof UserBadge ? $badge->getAttributes()[ApiTokenHandler::IMPERSONATOR] ?? null : null;
        if (!$impersonator instanceof AbstractUser) {
            return;
        }

        $token = $event->getAuthenticatedToken();
        $user = $token->getUser();
        $original = new UsernamePasswordToken($impersonator, 'api', $impersonator->getRoles());
        if (!$this->enabled || !$user instanceof AbstractUser || !$this->manager->isAllowed($original, $user)) {
            throw new BadCredentialsException('Invalid access token.');
        }
        $event->setAuthenticatedToken(new SwitchUserToken($user, 'api', $user->getRoles(), $original));
    }

    #[AsEventListener]
    public function onController(ControllerEvent $event): void
    {
        $route = $event->getRequest()->attributes->getString('_route');
        if (!str_starts_with($route, 'core_account') && !str_starts_with($route, 'core_api_account')) {
            return;
        }
        if ($this->tokenStorage->getToken() instanceof SwitchUserToken && !\in_array($route, self::OPEN_ROUTES, true)) {
            throw new AccessDeniedHttpException('Not during an impersonation.');
        }
    }

    /**
     * A page refused to the user, in the back-office: says so with the way back, since the rest
     * of the back-office may be closed to them too. After the firewall (1).
     */
    #[AsEventListener(priority: -2)]
    public function onException(ExceptionEvent $event): void
    {
        $route = $event->getRequest()->attributes->getString('_route');
        if (!$event->getThrowable() instanceof AccessDeniedHttpException || !str_starts_with($route, 'core_') || $event->getRequest()->attributes->has('_core_api')) {
            return;
        }
        if ($this->tokenStorage->getToken() instanceof SwitchUserToken) {
            $event->setResponse(new Response($this->twig->render('@CrudKit/impersonation/denied.html.twig'), Response::HTTP_FORBIDDEN));
        }
    }
}

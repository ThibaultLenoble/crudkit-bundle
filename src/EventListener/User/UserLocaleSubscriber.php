<?php

declare(strict_types=1);

namespace CrudKit\Bundle\EventListener\User;

use CrudKit\Bundle\Entity\User\AbstractUser;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\KernelEvents;
use Symfony\Component\Security\Http\Event\LoginSuccessEvent;

/**
 * Interface language of the logged-in user: read from the account at login, kept in the
 * session, applied to every request before the translator runs. Only enabled locales apply.
 */
final class UserLocaleSubscriber implements EventSubscriberInterface
{
    public const string SESSION_KEY = '_crud_kit_locale';

    /**
     * @param list<string> $enabledLocales framework.enabled_locales; empty accepts any valid locale
     */
    public function __construct(
        #[Autowire(param: 'kernel.enabled_locales')]
        private readonly array $enabledLocales = [],
    ) {
    }

    public static function getSubscribedEvents(): array
    {
        return [
            // Before the LocaleListener (16), long before the firewall (8)
            KernelEvents::REQUEST => ['onRequest', 20],
            LoginSuccessEvent::class => 'onLoginSuccess',
        ];
    }

    public function onRequest(RequestEvent $event): void
    {
        $request = $event->getRequest();
        if (!$event->isMainRequest() || !$request->hasPreviousSession()) {
            return;
        }

        $locale = $request->getSession()->get(self::SESSION_KEY);
        if (\is_string($locale) && $this->isEnabled($locale)) {
            $request->setLocale($locale);
        }
    }

    public function onLoginSuccess(LoginSuccessEvent $event): void
    {
        $user = $event->getUser();
        // The API is stateless: it must not open a session
        if (!$user instanceof AbstractUser || $event->getRequest()->attributes->getBoolean('_stateless')) {
            return;
        }

        $session = $event->getRequest()->getSession();
        $locale = $user->getLocale();
        if (null !== $locale && $this->isEnabled($locale)) {
            $session->set(self::SESSION_KEY, $locale);
        } else {
            $session->remove(self::SESSION_KEY);
        }
    }

    private function isEnabled(string $locale): bool
    {
        return [] === $this->enabledLocales || \in_array($locale, $this->enabledLocales, true);
    }
}

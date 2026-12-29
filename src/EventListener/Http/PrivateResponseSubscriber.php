<?php

declare(strict_types=1);

namespace CrudKit\Bundle\EventListener\Http;

use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpKernel\Event\ResponseEvent;

/**
 * Back-office responses hold private data: never kept by a shared cache nor by the browser
 * (history, back button after logout), and so do those of the API. Every response under their
 * prefixes, those of the application included, redirects and errors too.
 */
final class PrivateResponseSubscriber
{
    public function __construct(
        #[Autowire(param: 'crud_kit.route_prefix')]
        private readonly string $adminPrefix,
        #[Autowire(param: 'crud_kit.api.prefix')]
        private readonly string $apiPrefix,
    ) {
    }

    #[AsEventListener]
    public function onResponse(ResponseEvent $event): void
    {
        $path = $event->getRequest()->getPathInfo();
        if (!$event->isMainRequest() || (!self::isUnder($path, $this->adminPrefix) && !self::isUnder($path, $this->apiPrefix))) {
            return;
        }

        $response = $event->getResponse();
        $response->setPrivate();
        $response->headers->addCacheControlDirective('no-store');
    }

    private static function isUnder(string $path, string $prefix): bool
    {
        return $path === $prefix || str_starts_with($path, $prefix . '/');
    }
}

<?php

declare(strict_types=1);

namespace CrudKit\Bundle\EventListener\Http;

use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpKernel\Event\ResponseEvent;

/**
 * Back-office responses hold private data: never kept by a shared cache nor by the browser
 * (history, back button after logout). Every page under the prefix, those of the application
 * included, redirects and errors too.
 */
final class PrivateResponseSubscriber
{
    public function __construct(
        #[Autowire(param: 'crud_kit.route_prefix')]
        private readonly string $prefix,
    ) {
    }

    #[AsEventListener]
    public function onResponse(ResponseEvent $event): void
    {
        $path = $event->getRequest()->getPathInfo();
        if (!$event->isMainRequest() || ($path !== $this->prefix && !str_starts_with($path, $this->prefix . '/'))) {
            return;
        }

        $response = $event->getResponse();
        $response->setPrivate();
        $response->headers->addCacheControlDirective('no-store');
    }
}

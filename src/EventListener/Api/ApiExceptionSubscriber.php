<?php

declare(strict_types=1);

namespace Tlenoble\CoreBundle\EventListener\Api;

use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Event\ExceptionEvent;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Symfony\Component\HttpKernel\KernelEvents;

/**
 * Errors of the API as RFC 9457 problem details. Runs after the firewall listener, which turns
 * missing credentials into 401 and refusals into HTTP exceptions. Never exposes the message of
 * an unexpected exception.
 */
final class ApiExceptionSubscriber implements EventSubscriberInterface
{
    public static function getSubscribedEvents(): array
    {
        return [KernelEvents::EXCEPTION => ['onException', -8]];
    }

    public function onException(ExceptionEvent $event): void
    {
        $request = $event->getRequest();
        if (!$request->attributes->has('_core_api') || 'json' !== $request->attributes->get('_format')) {
            return;
        }

        $exception = $event->getThrowable();
        $status = $exception instanceof HttpExceptionInterface ? $exception->getStatusCode() : Response::HTTP_INTERNAL_SERVER_ERROR;
        $headers = $exception instanceof HttpExceptionInterface ? $exception->getHeaders() : [];

        $event->setResponse(self::problem($status, $headers));
    }

    /**
     * @param array<mixed>         $headers
     * @param array<string, mixed> $extra
     */
    public static function problem(int $status, array $headers = [], array $extra = []): JsonResponse
    {
        $response = new JsonResponse(
            ['type' => 'about:blank', 'title' => Response::$statusTexts[$status] ?? 'Error', 'status' => $status, ...$extra],
            $status,
            [...$headers, 'Content-Type' => 'application/problem+json'],
        );
        $response->setPrivate();
        $response->headers->addCacheControlDirective('no-store');

        return $response;
    }
}

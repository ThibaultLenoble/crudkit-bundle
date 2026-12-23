<?php

declare(strict_types=1);

namespace Tlenoble\CoreBundle\EventListener\Http;

use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpKernel\Event\ResponseEvent;
use Symfony\Component\HttpKernel\KernelEvents;
use Tlenoble\CoreBundle\Security\Http\ContentSecurityPolicy;
use Tlenoble\CoreBundle\Security\Http\CspNonce;

/**
 * Adds the security headers to every main response. A header the controller already set is
 * kept, so a single page can loosen or tighten its own policy.
 */
final readonly class SecurityHeadersSubscriber implements EventSubscriberInterface
{
    private const array STATIC_HEADERS = [
        'X-Content-Type-Options' => 'nosniff',
        'X-Frame-Options' => 'DENY',
        'Referrer-Policy' => 'same-origin',
        'Permissions-Policy' => 'camera=(), microphone=(), geolocation=(), payment=(), usb=(), browsing-topics=()',
        'Cross-Origin-Opener-Policy' => 'same-origin',
        'Cross-Origin-Resource-Policy' => 'same-origin',
    ];

    public function __construct(
        private ContentSecurityPolicy $contentSecurityPolicy,
        private CspNonce $cspNonce,
        private int $hstsMaxAge,
    ) {
    }

    public static function getSubscribedEvents(): array
    {
        // Before the web debug toolbar (-128), which adds its own nonces to this CSP
        return [KernelEvents::RESPONSE => ['onResponse', 0]];
    }

    public function onResponse(ResponseEvent $event): void
    {
        if (!$event->isMainRequest()) {
            return;
        }

        $request = $event->getRequest();
        $headers = $event->getResponse()->headers;

        foreach (self::STATIC_HEADERS as $name => $value) {
            if (!$headers->has($name)) {
                $headers->set($name, $value);
            }
        }

        if (!$headers->has('Content-Security-Policy')) {
            $headers->set('Content-Security-Policy', $this->contentSecurityPolicy->build($this->cspNonce->forRequest($request)));
        }

        // Only over HTTPS: browsers ignore it on HTTP, and it must not pin a host that has no TLS
        if ($this->hstsMaxAge > 0 && $request->isSecure() && !$headers->has('Strict-Transport-Security')) {
            $headers->set('Strict-Transport-Security', 'max-age=' . $this->hstsMaxAge . '; includeSubDomains');
        }
    }
}

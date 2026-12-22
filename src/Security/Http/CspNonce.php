<?php

declare(strict_types=1);

namespace Tlenoble\CoreBundle\Security\Http;

use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;

/**
 * One random nonce per main request, shared by the templates and the CSP header.
 */
final readonly class CspNonce
{
    private const string ATTRIBUTE = '_tlenoble_core_csp_nonce';

    public function __construct(
        private RequestStack $requestStack,
    ) {
    }

    public function get(): string
    {
        $request = $this->requestStack->getMainRequest();
        if (!$request instanceof Request) {
            throw new \LogicException('A CSP nonce needs a request.');
        }

        return $this->forRequest($request);
    }

    public function forRequest(Request $request): string
    {
        $nonce = $request->attributes->get(self::ATTRIBUTE);
        if (\is_string($nonce)) {
            return $nonce;
        }

        // 18 random bytes: 144 bits, base64 without padding
        $nonce = base64_encode(random_bytes(18));
        $request->attributes->set(self::ATTRIBUTE, $nonce);

        return $nonce;
    }
}

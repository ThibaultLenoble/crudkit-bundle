<?php

declare(strict_types=1);

namespace Tlenoble\CoreBundle\Twig\Http;

use Tlenoble\CoreBundle\Security\Http\CspNonce;
use Twig\Attribute\AsTwigFunction;

final readonly class CspNonceExtension
{
    public function __construct(
        private CspNonce $cspNonce,
    ) {
    }

    /**
     * Nonce of the current request, for `<script nonce="{{ core_csp_nonce() }}">` and `importmap()`.
     */
    #[AsTwigFunction('core_csp_nonce')]
    public function nonce(): string
    {
        return $this->cspNonce->get();
    }
}

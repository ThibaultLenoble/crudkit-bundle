<?php

declare(strict_types=1);

namespace CrudKit\Bundle\Twig\Http;

use CrudKit\Bundle\Security\Http\CspNonce;
use Twig\Attribute\AsTwigFunction;

final class CspNonceExtension
{
    public function __construct(
        private readonly CspNonce $cspNonce,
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

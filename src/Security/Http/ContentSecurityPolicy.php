<?php

declare(strict_types=1);

namespace Tlenoble\CoreBundle\Security\Http;

/**
 * Builds the Content-Security-Policy header: strict defaults, the request nonce on scripts and
 * styles (no inline code without it), plus the sources an application adds per directive.
 */
final readonly class ContentSecurityPolicy
{
    /**
     * Directives an application may extend.
     */
    public const array DIRECTIVES = [
        'default-src', 'script-src', 'style-src', 'img-src', 'font-src', 'connect-src', 'media-src',
        'object-src', 'frame-src', 'worker-src', 'manifest-src', 'base-uri', 'form-action', 'frame-ancestors',
    ];

    /**
     * Sources an application may never add: they reopen the doors the policy closes.
     */
    public const array FORBIDDEN_SOURCES = ["'unsafe-inline'", "'unsafe-eval'", "'unsafe-hashes'", '*', 'http:', 'https:', 'data:', 'blob:'];

    private const array DEFAULTS = [
        'default-src' => ["'self'"],
        'script-src' => ["'self'"],
        'style-src' => ["'self'"],
        'img-src' => ["'self'", 'data:'],
        'font-src' => ["'self'"],
        'connect-src' => ["'self'"],
        'object-src' => ["'none'"],
        'base-uri' => ["'self'"],
        'form-action' => ["'self'"],
        'frame-ancestors' => ["'none'"],
    ];

    /**
     * @param array<string, list<string>> $extraSources directive => sources added to the defaults
     */
    public function __construct(
        private array $extraSources = [],
    ) {
    }

    public function build(string $nonce): string
    {
        $directives = self::DEFAULTS;
        foreach ($this->extraSources as $directive => $sources) {
            $directives[$directive] = array_values(array_unique([...$directives[$directive] ?? [], ...$sources]));
        }

        $nonceSource = "'nonce-" . $nonce . "'";
        $directives['script-src'][] = $nonceSource;
        $directives['style-src'][] = $nonceSource;

        $parts = [];
        foreach ($directives as $directive => $sources) {
            $parts[] = $directive . ' ' . implode(' ', $sources);
        }

        return implode('; ', $parts);
    }
}

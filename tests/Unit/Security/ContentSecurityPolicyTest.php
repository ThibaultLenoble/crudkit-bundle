<?php

declare(strict_types=1);

namespace Tlenoble\CoreBundle\Tests\Unit\Security;

use PHPUnit\Framework\TestCase;
use Tlenoble\CoreBundle\Security\Http\ContentSecurityPolicy;

final class ContentSecurityPolicyTest extends TestCase
{
    public function testDefaultPolicyIsStrict(): void
    {
        $policy = new ContentSecurityPolicy()->build('abc');

        self::assertSame(
            "default-src 'self'; script-src 'self' 'nonce-abc'; style-src 'self' 'nonce-abc'; img-src 'self' data:; font-src 'self'; "
            . "connect-src 'self'; object-src 'none'; base-uri 'self'; form-action 'self'; frame-ancestors 'none'",
            $policy,
        );
    }

    public function testExtraSourcesAreAddedOnceWithoutDroppingTheDefaults(): void
    {
        $policy = new ContentSecurityPolicy([
            'img-src' => ['https://cdn.example.com', "'self'"],
            'frame-src' => ['https://player.example.com'],
        ])->build('abc');

        self::assertStringContainsString("img-src 'self' data: https://cdn.example.com;", $policy);
        self::assertStringContainsString('frame-src https://player.example.com', $policy);
        self::assertStringContainsString("script-src 'self' 'nonce-abc'", $policy);
    }
}

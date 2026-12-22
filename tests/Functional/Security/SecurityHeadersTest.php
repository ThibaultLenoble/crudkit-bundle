<?php

declare(strict_types=1);

namespace Tlenoble\CoreBundle\Tests\Functional\Security;

use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class SecurityHeadersTest extends WebTestCase
{
    public function testEveryResponseGetsTheSecurityHeaders(): void
    {
        $client = self::createClient();
        $client->request('GET', '/page');

        self::assertResponseIsSuccessful();
        self::assertResponseHeaderSame('X-Content-Type-Options', 'nosniff');
        self::assertResponseHeaderSame('X-Frame-Options', 'DENY');
        self::assertResponseHeaderSame('Referrer-Policy', 'same-origin');
        self::assertResponseHeaderSame('Cross-Origin-Opener-Policy', 'same-origin');
        self::assertResponseHeaderSame('Cross-Origin-Resource-Policy', 'same-origin');
        self::assertResponseHasHeader('Permissions-Policy');
    }

    public function testErrorPagesGetTheSecurityHeadersToo(): void
    {
        // Without debug: in debug, Symfony drops the CSP of error pages for its exception page
        $client = self::createClient(['debug' => false]);
        $client->request('GET', '/does-not-exist');

        self::assertResponseStatusCodeSame(404);
        self::assertResponseHeaderSame('X-Frame-Options', 'DENY');
        self::assertResponseHasHeader('Content-Security-Policy');
    }

    public function testInlineScriptRunsOnlyWithTheNonceOfTheRequest(): void
    {
        $client = self::createClient();
        $crawler = $client->request('GET', '/page');

        $csp = (string) $client->getResponse()->headers->get('Content-Security-Policy');
        $nonce = (string) $crawler->filter('script')->attr('nonce');

        self::assertMatchesRegularExpression('#^[A-Za-z0-9+/]{24}$#', $nonce);
        self::assertStringContainsString("script-src 'self' 'nonce-" . $nonce . "'", $csp);
        self::assertStringContainsString("style-src 'self' 'nonce-" . $nonce . "'", $csp);
        self::assertStringNotContainsString('unsafe-inline', $csp);
        self::assertStringContainsString("frame-ancestors 'none'", $csp);
        self::assertStringContainsString("object-src 'none'", $csp);
    }

    public function testNonceChangesOnEveryRequest(): void
    {
        $client = self::createClient();

        $first = (string) $client->request('GET', '/page')->filter('script')->attr('nonce');
        $second = (string) $client->request('GET', '/page')->filter('script')->attr('nonce');

        self::assertNotSame($first, $second);
    }

    public function testHstsIsSentOverHttpsOnly(): void
    {
        $client = self::createClient();

        $client->request('GET', 'http://localhost/page');
        self::assertResponseNotHasHeader('Strict-Transport-Security');

        $client->request('GET', 'https://localhost/page');
        self::assertResponseHeaderSame('Strict-Transport-Security', 'max-age=31536000; includeSubDomains');
    }

    public function testHeaderSetByTheControllerIsKept(): void
    {
        $client = self::createClient();
        $client->request('GET', '/page/embeddable');

        self::assertResponseHeaderSame('X-Frame-Options', 'SAMEORIGIN');
    }
}

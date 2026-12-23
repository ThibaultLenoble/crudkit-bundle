<?php

declare(strict_types=1);

namespace CrudKit\Bundle\Tests\Functional\Ui;

use CrudKit\Bundle\Tests\Functional\TestHelpers;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\BrowserKit\Cookie;

final class ThemeTest extends WebTestCase
{
    use TestHelpers;

    private KernelBrowser $client;

    protected function setUp(): void
    {
        $this->client = self::createClient();
        // The switch is in the user panel of the back-office
        $this->client->loginUser($this->account(['ROLE_ADMIN']));
    }

    public function testAnonymousVisitorCannotUseTheSwitch(): void
    {
        $this->client->getCookieJar()->clear();
        $this->client->request('POST', '/admin/theme', ['theme' => 'dark', 'target' => '/admin/login']);

        self::assertResponseRedirects('/admin/login');
        self::assertNull($this->client->getCookieJar()->get('core_theme'));
    }

    public function testThemeIsStoredInACookieAndApplied(): void
    {
        $this->choose('dark', '/admin/product?page=2');

        self::assertResponseRedirects('/admin/product?page=2', 303);
        $cookie = $this->client->getCookieJar()->get('core_theme');
        self::assertNotNull($cookie);
        self::assertSame('dark', $cookie->getValue());
        self::assertTrue($cookie->isHttpOnly());

        $crawler = $this->client->request('GET', '/admin/');
        self::assertSame('dark', $crawler->filter('html')->attr('data-theme'));
        self::assertSame('true', $crawler->filter('.c-theme button[value="dark"]')->attr('aria-pressed'));
    }

    public function testSystemThemeRemovesTheCookie(): void
    {
        $this->choose('dark', '/admin/');
        $this->choose('auto', '/admin/');

        self::assertNull($this->client->getCookieJar()->get('core_theme'));
        self::assertNull($this->client->request('GET', '/admin/')->filter('html')->attr('data-theme'));
    }

    public function testForgedCookieValueIsIgnored(): void
    {
        $this->client->getCookieJar()->set(new Cookie('core_theme', '"><script>'));

        self::assertNull($this->client->request('GET', '/admin/login')->filter('html')->attr('data-theme'));
    }

    public function testRequestWithoutTheCsrfTokenIsRefused(): void
    {
        $this->client->request('POST', '/admin/theme', ['theme' => 'dark', 'target' => '/admin/', '_display_token' => 'forged']);

        self::assertResponseStatusCodeSame(403);
        self::assertNull($this->client->getCookieJar()->get('core_theme'));
    }

    public function testThemeCannotBeChangedWithGet(): void
    {
        $this->client->request('GET', '/admin/theme?theme=dark');

        self::assertResponseStatusCodeSame(405);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function foreignTargets(): iterable
    {
        yield 'other site' => ['https://evil.example/'];
        yield 'protocol relative' => ['//evil.example/'];
        yield 'backslash' => ['/\evil.example/'];
        yield 'javascript' => ['javascript:alert(1)'];
        yield 'empty' => [''];
    }

    #[DataProvider('foreignTargets')]
    public function testRedirectStaysOnTheSite(string $target): void
    {
        $this->choose('light', $target);

        self::assertResponseRedirects('/admin/', 303);
    }

    public function testBackgroundRequestGetsAnEmptyAnswer(): void
    {
        $crawler = $this->client->request('GET', '/admin/product');
        $token = (string) $crawler->filter('.c-theme input[name="_display_token"]')->attr('value');
        self::assertCount(1, $crawler->filter('script[type="module"][nonce][src*="display"]'));

        $this->client->xmlHttpRequest('POST', '/admin/theme', ['theme' => 'dark', 'target' => '/admin/product', '_display_token' => $token]);

        self::assertResponseStatusCodeSame(204);
        self::assertSame('dark', $this->client->getCookieJar()->get('core_theme')?->getValue());
    }

    public function testBackgroundRequestStillNeedsTheCsrfToken(): void
    {
        $this->client->xmlHttpRequest('POST', '/admin/theme', ['theme' => 'dark', 'target' => '/admin/', '_display_token' => 'forged']);

        self::assertResponseStatusCodeSame(403);
        self::assertNull($this->client->getCookieJar()->get('core_theme'));
    }

    public function testMenuCannotBeFoldedAnyMore(): void
    {
        $this->client->request('POST', '/admin/menu', ['menu' => 'folded', 'target' => '/admin/']);

        self::assertResponseStatusCodeSame(404);
        self::assertNull($this->client->getCookieJar()->get('core_menu'));
    }

    private function choose(string $theme, string $target): void
    {
        $crawler = $this->client->request('GET', '/admin/');
        $token = (string) $crawler->filter('input[name="_display_token"]')->attr('value');

        $this->client->request('POST', '/admin/theme', ['theme' => $theme, 'target' => $target, '_display_token' => $token]);
    }
}

<?php

declare(strict_types=1);

namespace Tlenoble\CoreBundle\Tests\Functional\Interface;

use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\BrowserKit\Cookie;
use Tlenoble\CoreBundle\Tests\App\Entity\User;

final class ThemeTest extends WebTestCase
{
    private KernelBrowser $client;

    protected function setUp(): void
    {
        $this->client = self::createClient();
        // The switches are in the sidebar of the back-office
        $user = new User()->setEmail(bin2hex(random_bytes(5)) . '@example.com')->setRoles(['ROLE_ADMIN'])->setPassword('not-used');
        $entityManager = self::getContainer()->get('doctrine.orm.entity_manager');
        self::assertInstanceOf(EntityManagerInterface::class, $entityManager);
        $entityManager->persist($user);
        $entityManager->flush();
        $this->client->loginUser($user);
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

    public function testMenuCanBeFoldedAndUnfolded(): void
    {
        $crawler = $this->client->request('GET', '/admin/product');
        self::assertStringNotContainsString('is-folded', (string) $crawler->filter('.l-shell')->attr('class'));
        $token = (string) $crawler->filter('.l-fold input[name="_display_token"]')->attr('value');

        $this->client->request('POST', '/admin/menu', ['menu' => 'folded', 'target' => '/admin/product', '_display_token' => $token]);
        self::assertResponseRedirects('/admin/product', 303);

        $crawler = $this->client->request('GET', '/admin/product');
        self::assertStringContainsString('is-folded', (string) $crawler->filter('.l-shell')->attr('class'));
        // Every group shown: none is exclusive any more
        self::assertCount(0, $crawler->filter('details[name]'));
        self::assertSame('unfolded', $crawler->filter('.l-fold button')->attr('value'));

        $this->client->request('POST', '/admin/menu', ['menu' => 'unfolded', 'target' => '/admin/product', '_display_token' => $token]);
        self::assertNull($this->client->getCookieJar()->get('core_menu'));
    }

    public function testBackgroundRequestGetsAnEmptyAnswer(): void
    {
        $crawler = $this->client->request('GET', '/admin/product');
        $token = (string) $crawler->filter('.l-fold input[name="_display_token"]')->attr('value');
        self::assertCount(1, $crawler->filter('script[type="module"][nonce][src*="display"]'));

        $this->client->xmlHttpRequest('POST', '/admin/menu', ['menu' => 'folded', 'target' => '/admin/product', '_display_token' => $token]);

        self::assertResponseStatusCodeSame(204);
        self::assertSame('folded', $this->client->getCookieJar()->get('core_menu')?->getValue());
    }

    public function testBackgroundRequestStillNeedsTheCsrfToken(): void
    {
        $this->client->xmlHttpRequest('POST', '/admin/menu', ['menu' => 'folded', 'target' => '/admin/', '_display_token' => 'forged']);

        self::assertResponseStatusCodeSame(403);
        self::assertNull($this->client->getCookieJar()->get('core_menu'));
    }

    public function testMenuFoldNeedsTheCsrfToken(): void
    {
        $this->client->request('POST', '/admin/menu', ['menu' => 'folded', 'target' => '/admin/', '_display_token' => 'forged']);

        self::assertResponseStatusCodeSame(403);
        self::assertNull($this->client->getCookieJar()->get('core_menu'));
    }

    private function choose(string $theme, string $target): void
    {
        $crawler = $this->client->request('GET', '/admin/');
        $token = (string) $crawler->filter('input[name="_display_token"]')->attr('value');

        $this->client->request('POST', '/admin/theme', ['theme' => $theme, 'target' => $target, '_display_token' => $token]);
    }
}

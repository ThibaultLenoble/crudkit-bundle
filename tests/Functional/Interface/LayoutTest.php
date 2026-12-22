<?php

declare(strict_types=1);

namespace Tlenoble\CoreBundle\Tests\Functional\Interface;

use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Tlenoble\CoreBundle\Tests\App\Entity\User;

final class LayoutTest extends WebTestCase
{
    private KernelBrowser $client;

    protected function setUp(): void
    {
        $this->client = self::createClient();
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function pages(): iterable
    {
        $pages = [
            '/admin/', '/admin/product', '/admin/product/new', '/admin/category', '/admin/account',
            '/admin/security/roles', '/admin/security/permissions', '/admin/security/users', '/admin/login', '/admin/password/forgot',
        ];
        foreach ($pages as $page) {
            yield $page => [$page];
        }
    }

    #[DataProvider('pages')]
    public function testPagesHaveNoInlineStyleOrScript(string $page): void
    {
        if (!str_ends_with($page, 'login') && !str_contains($page, 'password')) {
            $this->logIn(['ROLE_SUPER_ADMIN']);
        }

        $crawler = $this->client->request('GET', $page);

        self::assertResponseIsSuccessful();
        $html = (string) $this->client->getResponse()->getContent();
        $csp = (string) $this->client->getResponse()->headers->get('Content-Security-Policy');
        self::assertStringNotContainsString('unsafe-inline', $csp);
        // The strict CSP would block them: no style attribute, no event handler attribute
        self::assertDoesNotMatchRegularExpression('/\sstyle=|\son[a-z]+=/i', $html);
        foreach ($crawler->filter('style, script') as $element) {
            self::assertInstanceOf(\DOMElement::class, $element);
            self::assertStringContainsString("'nonce-" . $element->getAttribute('nonce') . "'", $csp);
        }
        self::assertCount(1, $crawler->filter('h1'));
        self::assertSelectorExists('meta[name="viewport"]');
        self::assertSelectorExists('link[rel="stylesheet"][href*="tlenoble_core/styles/layers"]');
    }

    public function testBrandColourIsSetByAStyleWithTheNonce(): void
    {
        $crawler = $this->client->request('GET', '/admin/login');

        self::assertStringContainsString('--core-brand:#4f46e5', $crawler->filter('style')->text());
        self::assertSame('Back-office', trim($crawler->filter('.l-topbar__brand span')->text()));
    }

    public function testMenuShowsOnlyWhatTheUserMayOpen(): void
    {
        $this->logIn(['ROLE_ADMIN']);
        $crawler = $this->client->request('GET', '/admin/');

        $links = $crawler->filter('.c-menu a')->each(static fn ($link): string => (string) $link->attr('href'));
        self::assertContains('/admin/product', $links);
        self::assertContains('/admin/category', $links);
        // Provider entry with no permission
        self::assertContains('/page', $links);
        // #[AsMenuItem] for super admins only, and the security screens
        self::assertNotContains('/admin/reports', $links);
        self::assertNotContains('/admin/security/roles', $links);
    }

    public function testMenuGroupsEntriesAndMarksTheCurrentPage(): void
    {
        $this->logIn(['ROLE_SUPER_ADMIN']);
        $crawler = $this->client->request('GET', '/admin/product/new');

        self::assertSame('/admin/product', $crawler->filter('.c-menu a[aria-current="page"]')->attr('href'));
        self::assertCount(1, $crawler->filter('[data-menu-group="catalog"] a[href="/admin/category"]'));
        self::assertCount(1, $crawler->filter('[data-menu-group="analytics"] a[href="/admin/reports"]'));
        self::assertCount(1, $crawler->filter('[data-menu-group="administration"] a[href="/admin/security/permissions"]'));
        // Ordered: "Sales reports" (order 0) before "Help" (order 50)
        self::assertSame(['Sales reports', 'Help'], $crawler->filter('[data-menu-group="analytics"] a')->each(static fn ($link): string => trim($link->text())));
    }

    public function testDashboardShowsATileForEachMenuEntry(): void
    {
        $this->logIn(['ROLE_ADMIN']);
        $crawler = $this->client->request('GET', '/admin/');

        self::assertCount(1, $crawler->filter('.c-bento a[href="/admin/product"]'));
        self::assertCount(0, $crawler->filter('.c-bento a[href="/admin/security/roles"]'));
    }

    public function testSlotContentIsRenderedEscapedWhereItIsDeclared(): void
    {
        $this->logIn(['ROLE_ADMIN']);

        $crawler = $this->client->request('GET', '/admin/');
        self::assertSame('<b>Maintenance</b> tonight', $crawler->filter('[data-slot-notice]')->text());
        self::assertStringContainsString('&lt;b&gt;Maintenance', (string) $this->client->getResponse()->getContent());

        // The content decides where it shows: product list only
        self::assertCount(1, $this->client->request('GET', '/admin/product')->filter('[data-slot-export]'));
        self::assertCount(0, $this->client->request('GET', '/admin/category')->filter('[data-slot-export]'));
    }

    public function testListRowsCarryTheirLabelForTheMobileLayout(): void
    {
        $this->logIn(['ROLE_ADMIN']);
        $crawler = $this->client->request('GET', '/admin/category');

        self::assertSelectorExists('table.c-table');
        foreach ($crawler->filter('tbody td:not(.c-table__actions):not(.c-table__empty)') as $cell) {
            self::assertInstanceOf(\DOMElement::class, $cell);
            self::assertNotSame('', $cell->getAttribute('data-label'));
        }
    }

    /**
     * @param list<string> $roles
     */
    private function logIn(array $roles): void
    {
        $entityManager = self::getContainer()->get(EntityManagerInterface::class);
        self::assertInstanceOf(EntityManagerInterface::class, $entityManager);
        $user = new User()->setEmail(bin2hex(random_bytes(5)) . '@example.com')->setRoles($roles)->setPassword('not-used');
        $entityManager->persist($user);
        $entityManager->flush();
        $this->client->loginUser($user);
    }
}

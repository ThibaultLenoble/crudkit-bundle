<?php

declare(strict_types=1);

namespace Tlenoble\CoreBundle\Tests\Functional\Interface;

use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Tlenoble\CoreBundle\Tests\App\Entity\Product;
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
            '/admin/security/roles', '/admin/security/roles/config/ROLE_ADMIN', '/admin/security/users', '/admin/api-docs', '/admin/login', '/admin/password/forgot',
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
        self::assertSame('Back-office', trim($crawler->filter('.c-brand > span:last-child')->text()));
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
        self::assertCount(1, $crawler->filter('[data-menu-group="administration"] a[href="/admin/security/users"]'));
        // Ordered: "Sales reports" (order 0) before "Help" (order 50)
        self::assertSame(['Sales reports', 'Help'], $crawler->filter('[data-menu-group="analytics"] a')->each(static fn ($link): string => trim($link->text())));
    }

    public function testGroupOfTheCurrentPageIsOpenAndActive(): void
    {
        $this->logIn(['ROLE_SUPER_ADMIN']);
        $crawler = $this->client->request('GET', '/admin/security/roles/new');

        // Exclusive accordion: every group shares the name, only the current one is open
        self::assertSame(['core-menu'], array_values(array_unique($crawler->filter('details.c-menu__group')->each(static fn ($group): string => (string) $group->attr('name')))));
        self::assertCount(1, $crawler->filter('details.c-menu__group[open]'));
        self::assertSame('administration', $crawler->filter('details[open]')->attr('data-menu-group'));
        self::assertStringContainsString('is-active', (string) $crawler->filter('details[open]')->attr('class'));
        // A sub-page of the roles keeps "Roles" active
        self::assertSame('/admin/security/roles', $crawler->filter('.c-menu__link.is-active')->attr('href'));
    }

    public function testPaginationLinksTwoPagesAroundTheCurrentOne(): void
    {
        $entityManager = self::getContainer()->get(EntityManagerInterface::class);
        self::assertInstanceOf(EntityManagerInterface::class, $entityManager);
        for ($i = 1; $i <= 95; ++$i) {
            $entityManager->persist(new Product()->setName(\sprintf('Item %03d', $i)));
        }
        $entityManager->flush();
        $this->logIn(['ROLE_ADMIN']);

        $crawler = $this->client->request('GET', '/admin/product?page=5&sort=name&direction=asc');

        $numbers = $crawler->filter('.c-pagination__pages .c-pagination__link')->each(static fn ($link): string => trim($link->text()));
        self::assertSame(['3', '4', '5', '6', '7'], array_values(array_filter($numbers, ctype_digit(...))));
        self::assertSame('5', trim($crawler->filter('[aria-current="page"].c-pagination__link')->text()));
        self::assertStringContainsString('page=1', (string) $crawler->filter('a[rel="first"]')->attr('href'));
        self::assertStringContainsString('page=10', (string) $crawler->filter('a[rel="last"]')->attr('href'));
        self::assertStringContainsString('sort=name', (string) $crawler->filter('a[rel="last"]')->attr('href'));

        // On the first page, no link back
        $crawler = $this->client->request('GET', '/admin/product');
        self::assertCount(0, $crawler->filter('a[rel="first"], a[rel="prev"]'));
        $numbers = $crawler->filter('.c-pagination__pages .c-pagination__link')->each(static fn ($link): string => trim($link->text()));
        self::assertSame(['1', '2', '3'], array_values(array_filter($numbers, ctype_digit(...))));
    }

    public function testListRowsOfferTheActionsTheUserMayDo(): void
    {
        $entityManager = self::getContainer()->get(EntityManagerInterface::class);
        self::assertInstanceOf(EntityManagerInterface::class, $entityManager);
        $product = new Product()->setName('Lamp');
        $entityManager->persist($product);
        $entityManager->flush();

        // Deleting a product is for super admins in the tests kernel
        $this->logIn(['ROLE_ADMIN']);
        $row = $this->client->request('GET', '/admin/product')->filter('tbody tr')->first();
        self::assertCount(1, $row->filter('a[href="/admin/product/' . $product->getId() . '"].c-icon-button'));
        self::assertCount(1, $row->filter('a[href="/admin/product/' . $product->getId() . '/edit"]'));
        self::assertCount(0, $row->filter('form[action$="/delete"]'));

        $this->logIn(['ROLE_SUPER_ADMIN']);
        $row = $this->client->request('GET', '/admin/product')->filter('tbody tr')->first();
        $form = $row->filter('dialog.c-modal form[method="post"][action="/admin/product/' . $product->getId() . '/delete"]');
        self::assertCount(1, $form);
        self::assertNotSame('', (string) $form->filter('input[name="_token"]')->attr('value'));
        // The trash button opens that modal
        $dialog = (string) $row->filter('dialog.c-modal')->attr('id');
        self::assertCount(1, $row->filter('button[command="show-modal"][commandfor="' . $dialog . '"]'));

        // Read-only resource: nothing to edit or delete
        $row = $this->client->request('GET', '/admin/category')->filter('tbody tr')->first();
        self::assertCount(0, $row->filter('a[href$="/edit"], form'));
    }

    public function testFieldsSitOnTheGridAndSingleCheckboxesAreToggles(): void
    {
        $this->logIn(['ROLE_ADMIN']);
        $crawler = $this->client->request('GET', '/admin/product/new');

        // A form without sections gets a single card
        self::assertCount(1, $crawler->filter('form.c-form > .c-card > .c-grid'));
        self::assertStringContainsString('c-field--full', (string) $crawler->filter('#product_name')->closest('.c-field')?->attr('class'));
        self::assertStringContainsString('c-field--half', (string) $crawler->filter('#product_price')->closest('.c-field')?->attr('class'));
        $toggle = $crawler->filter('label.c-switch input#product_active');
        self::assertCount(1, $toggle);
        self::assertSame('switch', $toggle->attr('role'));
        self::assertSame('checkbox', $toggle->attr('type'));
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

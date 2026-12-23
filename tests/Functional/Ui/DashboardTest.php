<?php

declare(strict_types=1);

namespace CrudKit\Bundle\Tests\Functional\Ui;

use CrudKit\Bundle\Tests\App\Dashboard\AdminNote;
use CrudKit\Bundle\Tests\App\Doctrine\QueryCounter;
use CrudKit\Bundle\Tests\Functional\Resource\CrudTestCase;

final class DashboardTest extends CrudTestCase
{
    protected function tearDown(): void
    {
        AdminNote::$silent = false;
        parent::tearDown();
    }

    public function testWidgetsAreShownInTheirOrder(): void
    {
        $this->product('Desk', 300);
        $this->product('Lamp', 40);
        $this->product('Chair', 120)->setActive(false);
        $this->entityManager()->flush();
        $this->logIn(['ROLE_SUPER_ADMIN']);

        $crawler = $this->client->request('GET', '/admin/');

        self::assertResponseIsSuccessful();
        $tiles = $crawler->filter('.c-dashboard__tile');
        self::assertCount(4, $tiles);
        self::assertStringContainsString('Pending reviews', $tiles->eq(0)->text());
        self::assertSame('2', $tiles->eq(1)->filter('.c-stat__value')->text());
        self::assertSame('/admin/product?f%5Bactive%5D=1', $tiles->eq(1)->filter('a')->attr('href'));
        self::assertStringContainsString('c-bento__wide', (string) $tiles->eq(2)->attr('class'));
        self::assertSame(['Lamp', 'Chair', 'Desk'], $tiles->eq(2)->filter('.c-latest__item a')->each(static fn ($link): string => $link->text()));
        // Newest log lines first (the account just created to log in), linked to their detail page
        $lines = $tiles->eq(3)->filter('.c-latest__item a');
        self::assertCount(3, $lines);
        self::assertStringEndsWith('@example.com', $lines->eq(0)->text());
        self::assertStringStartsWith('/admin/audit_log/', (string) $tiles->eq(3)->filter('.c-latest__item a')->attr('href'));
    }

    public function testWidgetNeedsItsPermission(): void
    {
        $this->logIn(['ROLE_ADMIN']);

        $crawler = $this->client->request('GET', '/admin/');

        self::assertResponseIsSuccessful();
        self::assertStringNotContainsString('Pending reviews', $crawler->filter('main')->text());
    }

    public function testResourceWidgetsHideWithoutTheRightToList(): void
    {
        $this->product('Desk');
        $this->logIn(['ROLE_ADMIN']);

        $crawler = $this->client->request('GET', '/admin/');

        self::assertResponseIsSuccessful();
        // The products stay, the activity log (super admins only) goes
        self::assertCount(2, $crawler->filter('.c-dashboard__tile'));
        self::assertStringNotContainsString('Recent activity', $crawler->filter('main')->text());
    }

    public function testWidgetWithNothingToShowIsHidden(): void
    {
        AdminNote::$silent = true;
        $this->logIn(['ROLE_SUPER_ADMIN']);

        $crawler = $this->client->request('GET', '/admin/');

        self::assertStringNotContainsString('Pending reviews', $crawler->filter('main')->text());
        self::assertCount(3, $crawler->filter('.c-dashboard__tile'));
    }

    public function testMenuEntriesHaveATileByDefault(): void
    {
        $this->logIn(['ROLE_SUPER_ADMIN']);

        $crawler = $this->client->request('GET', '/admin/');

        self::assertResponseIsSuccessful();
        self::assertContains('/admin/product', $crawler->filter('main .c-tile a')->each(static fn ($link): string => (string) $link->attr('href')));
    }

    public function testMenuTilesCanBeTurnedOff(): void
    {
        self::ensureKernelShutdown();
        $this->client = self::createClient(['environment' => 'test_no_menu_tiles']);
        $this->logIn(['ROLE_SUPER_ADMIN']);

        $crawler = $this->client->request('GET', '/admin/');

        self::assertResponseIsSuccessful();
        self::assertCount(0, $crawler->filter('main .c-tile'));
        // The widgets and the menu stay
        self::assertCount(4, $crawler->filter('.c-dashboard__tile'));
        self::assertContains('/admin/product', $crawler->filter('.c-menu a')->each(static fn ($link): string => (string) $link->attr('href')));
    }

    public function testEachResourceWidgetCostsOneQuery(): void
    {
        foreach (range(1, 8) as $i) {
            $this->product('Item ' . $i, $i * 10);
        }
        $this->logIn(['ROLE_SUPER_ADMIN']);
        $this->client->request('GET', '/admin/');
        $baseline = \count(QueryCounter::$queries);

        QueryCounter::reset();
        $this->client->request('GET', '/admin/');

        self::assertResponseIsSuccessful();
        // User refresh + one query per resource tile (a count, two row lists), nothing per row
        self::assertCount(4, QueryCounter::$queries, implode("\n", QueryCounter::$queries));
        self::assertGreaterThan(0, $baseline);
    }
}

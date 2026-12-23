<?php

declare(strict_types=1);

namespace CrudKit\Bundle\Tests\Functional\Resource;

use CrudKit\Bundle\Tests\App\Doctrine\QueryCounter;

final class CrudListTest extends CrudTestCase
{
    public function testListIsSortedByTheDefaultField(): void
    {
        $this->product('Desk');
        $this->product('Chair');
        $this->logIn();

        $this->client->request('GET', '/admin/product');

        self::assertResponseIsSuccessful();
        self::assertSame(['Chair', 'Desk'], $this->column(0));
    }

    public function testListCanBeSortedByASortableField(): void
    {
        $this->product('Cheap', 10);
        $this->product('Dear', 900);
        $this->logIn();

        $this->client->request('GET', '/admin/product?sort=price&direction=desc');

        self::assertSame(['Dear', 'Cheap'], $this->column(0));
    }

    public function testOnlySortableColumnsShowASortMark(): void
    {
        $this->product('Lamp', 10);
        $this->logIn();

        $crawler = $this->client->request('GET', '/admin/product?sort=price&direction=desc');

        // name, price and category.name are sortable, active is not
        self::assertCount(3, $crawler->filter('thead a.c-table__sort'));
        $active = $crawler->filter('thead th')->eq(2);
        self::assertCount(0, $active->filter('a, .c-icon'));
        // The sorted column shows its direction, the others the up-down mark
        self::assertSame('descending', $crawler->filter('thead a[aria-sort]')->attr('aria-sort'));
        self::assertCount(2, $crawler->filter('thead a.c-table__sort use[href$="#chevrons-up-down"]'));
    }

    public function testSortOnAFieldOutsideTheWhitelistIsIgnored(): void
    {
        $this->product('Desk');
        $this->product('Chair');
        $this->logIn();

        foreach (['featured', 'id', 'name; DROP TABLE product', 'active'] as $sort) {
            $this->client->request('GET', '/admin/product?' . http_build_query(['sort' => $sort]));

            self::assertResponseIsSuccessful();
            self::assertSame(['Chair', 'Desk'], $this->column(0), $sort);
        }
    }

    public function testSearchLooksInTheTextFieldsAndTheAssociation(): void
    {
        $tools = $this->category('Garden tools');
        $this->product('Spade', category: $tools);
        $this->product('Lamp');
        $this->logIn();

        $this->client->request('GET', '/admin/product?q=SPA');
        self::assertSame(['Spade'], $this->column(0));

        $this->client->request('GET', '/admin/product?q=garden');
        self::assertSame(['Spade'], $this->column(0));
        self::assertSame(['Garden tools'], $this->column(3));
    }

    public function testSearchIgnoresTheFieldsOutsideItsList(): void
    {
        $this->product('Desk', 4242)->setFeatured(true);
        $this->entityManager()->flush();
        $this->logIn();

        // Price and featured are not searchable: no match through them
        $this->client->request('GET', '/admin/product?q=4242');
        self::assertSelectorTextContains('tbody', 'Nothing here yet.');
    }

    public function testSearchWildcardsAreLiteral(): void
    {
        $this->product('50% off');
        $this->product('500 W');
        $this->logIn();

        $this->client->request('GET', '/admin/product?q=' . rawurlencode('50%'));
        self::assertSame(['50% off'], $this->column(0));

        $this->client->request('GET', '/admin/product?q=_');
        self::assertSelectorTextContains('tbody', 'Nothing here yet.');
    }

    public function testListCanBeSortedByTheFieldOfAnAssociation(): void
    {
        $this->product('Lamp', category: $this->category('Office'));
        $this->product('Chair', category: $this->category('Garden'));
        $this->logIn();

        $this->client->request('GET', '/admin/product?sort=category.name&direction=asc');

        self::assertSame(['Chair', 'Lamp'], $this->column(0));
    }

    public function testStartsWithSearchMatchesTheBeginningOnly(): void
    {
        $this->category('Lighting');
        $this->category('Highlights');
        $this->logIn(['ROLE_ADMIN', 'ROLE_EDITOR']);

        $this->client->request('GET', '/admin/category?q=LIG');
        self::assertSame(['Lighting'], $this->column(0));

        $this->client->request('GET', '/admin/category?q=ight');
        self::assertSelectorNotExists('tbody a[href^="/admin/category/"]');
    }

    public function testListIsPaginated(): void
    {
        for ($i = 1; $i <= 12; ++$i) {
            $this->product(\sprintf('Item %02d', $i));
        }
        $this->logIn();

        $this->client->request('GET', '/admin/product?page=2');

        self::assertSame(['Item 11', 'Item 12'], $this->column(0));
        self::assertSelectorTextContains('main', '12 items');
        self::assertSelectorExists('a[rel=prev]');
        self::assertSelectorNotExists('a[rel=next]');
    }

    public function testPageSizeCanBeChosenAmongTheOfferedOnes(): void
    {
        for ($i = 0; $i < 30; ++$i) {
            $this->product(\sprintf('Item %02d', $i));
        }
        $this->logIn();

        $crawler = $this->client->request('GET', '/admin/product?perPage=25&q=item');
        self::assertCount(25, $this->column(0));
        self::assertSame(['10', '25', '50', '100'], $crawler->filter('select[name="perPage"] option')->each(static fn ($option): string => $option->text()));
        self::assertSame('25', $crawler->filter('select[name="perPage"] option[selected]')->attr('value'));
        // The selector keeps the search, the page links keep the size
        self::assertSame('item', $crawler->filter('form.c-per-page input[name="q"]')->attr('value'));
        self::assertStringContainsString('perPage=25', (string) $crawler->filter('.c-pagination a[rel="next"]')->attr('href'));

        // A size that is not offered falls back to the default one
        foreach (['7', '1000', '-5', 'abc'] as $size) {
            $this->client->request('GET', '/admin/product?perPage=' . $size);
            self::assertCount(10, $this->column(0), $size);
        }
    }

    public function testOutOfRangePageValuesFallBackToTheFirstPage(): void
    {
        $this->product('Lamp');
        $this->logIn();

        foreach (['-1', 'abc', '99999999999'] as $page) {
            $this->client->request('GET', '/admin/product?page=' . $page);
            self::assertResponseIsSuccessful();
            self::assertSame(['Lamp'], $this->column(0), $page);
        }
    }

    public function testListQueryCountDoesNotGrowWithTheItems(): void
    {
        $categories = [$this->category('A'), $this->category('B'), $this->category('C')];
        for ($i = 0; $i < 30; ++$i) {
            $this->product('Item ' . $i, $i, $categories[$i % 3]);
        }
        $this->logIn();
        $this->client->request('GET', '/admin/product');

        QueryCounter::reset();
        $this->client->request('GET', '/admin/product?page=2&q=item');

        self::assertResponseIsSuccessful();
        self::assertCount(10, $this->column(0));
        // User refresh + rows (one join) + count + the categories offered by the category filter
        self::assertCount(4, QueryCounter::$queries, implode("\n", QueryCounter::$queries));
    }

    public function testFirstPageThatIsNotFullNeedsNoCountQuery(): void
    {
        $this->product('Lamp');
        $this->logIn();
        $this->client->request('GET', '/admin/product');

        QueryCounter::reset();
        $this->client->request('GET', '/admin/product');

        // User refresh + rows + the categories offered by the category filter
        self::assertCount(3, QueryCounter::$queries, implode("\n", QueryCounter::$queries));
    }

    public function testHomeListsTheResourcesTheUserMayOpen(): void
    {
        $this->logIn();

        $this->client->request('GET', '/admin/');

        self::assertSelectorExists('nav a[href="/admin/product"]');
        self::assertSelectorExists('nav a[href="/admin/category"]');
    }
}

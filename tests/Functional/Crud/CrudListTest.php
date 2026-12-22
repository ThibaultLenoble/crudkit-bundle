<?php

declare(strict_types=1);

namespace Tlenoble\CoreBundle\Tests\Functional\Crud;

use Tlenoble\CoreBundle\Tests\App\Doctrine\QueryCounter;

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

    public function testSortOnAFieldOutsideTheWhitelistIsIgnored(): void
    {
        $this->product('Desk');
        $this->product('Chair');
        $this->logIn();

        foreach (['featured', 'id', 'name; DROP TABLE product', 'category.name'] as $sort) {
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
        // User refresh + rows (one join) + count
        self::assertCount(3, QueryCounter::$queries, implode("\n", QueryCounter::$queries));
    }

    public function testFirstPageThatIsNotFullNeedsNoCountQuery(): void
    {
        $this->product('Lamp');
        $this->logIn();
        $this->client->request('GET', '/admin/product');

        QueryCounter::reset();
        $this->client->request('GET', '/admin/product');

        self::assertCount(2, QueryCounter::$queries, implode("\n", QueryCounter::$queries));
    }

    public function testHomeListsTheResourcesTheUserMayOpen(): void
    {
        $this->logIn();

        $this->client->request('GET', '/admin/');

        self::assertSelectorExists('nav a[href="/admin/product"]');
        self::assertSelectorExists('nav a[href="/admin/category"]');
    }
}

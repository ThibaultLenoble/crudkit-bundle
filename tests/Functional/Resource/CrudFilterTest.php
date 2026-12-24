<?php

declare(strict_types=1);

namespace CrudKit\Bundle\Tests\Functional\Resource;

use CrudKit\Bundle\Tests\App\Doctrine\QueryCounter;

final class CrudFilterTest extends CrudTestCase
{
    public function testBooleanFilter(): void
    {
        $this->product('Desk');
        $this->product('Chair')->setActive(false);
        $this->entityManager()->flush();
        $this->logIn();

        $this->client->request('GET', '/admin/product?f[active]=0');
        self::assertSame(['Chair'], $this->column(0));

        $this->client->request('GET', '/admin/product?f[active]=1');
        self::assertSame(['Desk'], $this->column(0));
    }

    public function testNumberRangeIncludesItsBounds(): void
    {
        $this->product('Cheap', 10);
        $this->product('Middle', 50);
        $this->product('Dear', 900);
        $this->logIn();

        $this->client->request('GET', '/admin/product?f[price][min]=10&f[price][max]=50');
        self::assertSame(['Cheap', 'Middle'], $this->column(0));

        $this->client->request('GET', '/admin/product?f[price][min]=51');
        self::assertSame(['Dear'], $this->column(0));
    }

    public function testTextFilterMatchesPartOfTheTextWhateverItsCase(): void
    {
        $this->category('Garden tools');
        $this->category('Kitchen');
        $this->logIn();

        $this->client->request('GET', '/admin/category?f[name]=GARDEN');
        self::assertSame(['Garden tools'], $this->column(0));
    }

    public function testTextFilterTakesTheWildcardsLiterally(): void
    {
        $this->category('Sale 50%');
        $this->category('Sale 500');
        $this->category('Snow_board');
        $this->category('Snowboard');
        $this->logIn();

        // % and _ match only themselves, never any text
        $this->client->request('GET', '/admin/category?' . http_build_query(['f' => ['name' => '50%']]));
        self::assertSame(['Sale 50%'], $this->column(0));
        $this->client->request('GET', '/admin/category?f[name]=w_b');
        self::assertSame(['Snow_board'], $this->column(0));
    }

    public function testDateRangeIncludesBothDays(): void
    {
        $this->product('Old')->setReleasedOn(new \DateTimeImmutable('2025-12-31'));
        $this->product('First')->setReleasedOn(new \DateTimeImmutable('2026-01-01'));
        $this->product('Last')->setReleasedOn(new \DateTimeImmutable('2026-01-31'));
        $this->product('Unknown');
        $this->entityManager()->flush();
        $this->logIn();

        $this->client->request('GET', '/admin/product?f[releasedOn][from]=2026-01-01&f[releasedOn][to]=2026-01-31');
        self::assertSame(['First', 'Last'], $this->column(0));

        $this->client->request('GET', '/admin/product?f[releasedOn][to]=2025-12-31');
        self::assertSame(['Old'], $this->column(0));
    }

    public function testAnImpossibleDateIsIgnored(): void
    {
        $this->product('Desk')->setReleasedOn(new \DateTimeImmutable('2026-03-03'));
        $this->product('Chair');
        $this->entityManager()->flush();
        $this->logIn();

        // 2026-02-31 does not exist: no filter rather than 3 March
        $this->client->request('GET', '/admin/product?f[releasedOn][from]=2026-02-31');
        self::assertSame(['Chair', 'Desk'], $this->column(0));
    }

    public function testEntityFilterKeepsTheChosenItems(): void
    {
        $garden = $this->category('Garden');
        $office = $this->category('Office');
        $this->product('Spade', category: $garden);
        $this->product('Lamp', category: $office);
        $this->product('Loose');
        $this->logIn();

        $this->client->request('GET', '/admin/product?' . http_build_query(['f' => ['category' => [(string) $garden->getId()]]]));
        self::assertSame(['Spade'], $this->column(0));

        $this->client->request('GET', '/admin/product?' . http_build_query(['f' => ['category' => [(string) $garden->getId(), (string) $office->getId()]]]));
        self::assertSame(['Lamp', 'Spade'], $this->column(0));
    }

    public function testFiltersCombineWithTheSearch(): void
    {
        $this->product('Desk lamp', 10);
        $this->product('Desk', 500);
        $this->product('Floor lamp', 20);
        $this->logIn();

        $this->client->request('GET', '/admin/product?q=lamp&f[price][max]=15');
        self::assertSame(['Desk lamp'], $this->column(0));
    }

    public function testInvalidOrUndeclaredFiltersAreIgnored(): void
    {
        $this->product('Desk')->setFeatured(true);
        $this->product('Chair');
        $this->entityManager()->flush();
        $this->logIn();

        $queries = [
            'f[featured]=1',                       // not a declared filter
            'f[active]=maybe',                     // not a boolean
            'f[price][min]=abc',                   // not a number
            'f[price][min]=1;DROP TABLE product',  // injection attempt
            'f[category][]=not-a-uuid',            // malformed identifier
            'f[category][]=01890a5d-ac96-774b-bcce-b302099a8057', // unknown item
            'f[name;x]=1',                         // invalid path
            'f=1',                                 // not an array
            'f[price][min][nested]=1',             // too deep
        ];
        foreach ($queries as $query) {
            $this->client->request('GET', '/admin/product?' . $query);

            self::assertResponseIsSuccessful($query);
            self::assertSame(['Chair', 'Desk'], $this->column(0), $query);
        }
    }

    public function testFilterKeepsTheQueryCount(): void
    {
        $category = $this->category('A');
        for ($i = 0; $i < 30; ++$i) {
            $this->product('Item ' . $i, $i, $category);
        }
        $this->logIn();
        $this->client->request('GET', '/admin/product');

        QueryCounter::reset();
        $this->client->request('GET', '/admin/product?page=2&f[price][min]=1&f[active]=1');

        self::assertResponseIsSuccessful();
        self::assertCount(10, $this->column(0));
        // User refresh + rows + count + the categories offered by the category filter
        self::assertCount(4, QueryCounter::$queries, implode("\n", QueryCounter::$queries));
    }

    public function testPrimaryFiltersAreInTheRowAndTheOthersBehindMore(): void
    {
        $this->product('Desk', category: $this->category('Office'));
        $this->logIn();

        $crawler = $this->client->request('GET', '/admin/product');
        // primaryFilters('category', 'price'), in this order; "active" and "releasedOn" behind "more"
        self::assertSame(['category', 'price'], $crawler->filter('.c-filters__pills > .c-pill[data-filter]')->each(static fn ($pill): string => (string) $pill->attr('data-filter')));
        $more = $crawler->filter('#core-filters-more [data-filter]')->each(static fn ($item): string => (string) $item->attr('data-filter'));
        self::assertSame(['active', 'releasedOn'], $more);
        // Phones: one "Filters" button lists every filter, primary ones first
        $all = $crawler->filter('#core-filters-all [data-filter]')->each(static fn ($item): string => (string) $item->attr('data-filter'));
        self::assertSame(['category', 'price', 'active', 'releasedOn'], $all);
        self::assertCount(1, $crawler->filter('.c-pill--all[popovertarget="core-filters-all"]'));
        self::assertStringContainsString('2', $crawler->filter('.c-pill--more:not(.c-pill--all)')->text());
        self::assertCount(0, $crawler->filter('.c-pill.is-active'));
        self::assertCount(0, $crawler->filter('.c-filters__clear'));
        // Every pill opens the panel of its fields, all in the one GET form
        foreach (['f[active]', 'f[price][min]', 'f[price][max]', 'f[category][]', 'q'] as $name) {
            self::assertGreaterThan(0, $crawler->filter('form.c-filters[method="get"] [name="' . $name . '"]')->count(), $name);
        }
        foreach ($crawler->filter('[popovertarget$="-panel"]')->each(static fn ($button): string => (string) $button->attr('popovertarget')) as $panel) {
            self::assertCount(1, $crawler->filter('#' . $panel . '.c-filters__panel[popover]'), $panel);
        }
        self::assertCount(0, $crawler->filter('[name^="f[featured]"]'));

        // A filter in use joins the row, with its value
        $crawler = $this->client->request('GET', '/admin/product?f[active]=1&q=de');
        $pills = $crawler->filter('.c-filters__pills > .c-pill[data-filter]')->each(static fn ($pill): string => (string) $pill->attr('data-filter'));
        self::assertSame(['category', 'price', 'active'], $pills);
        // "releasedOn" still waits behind "more"
        self::assertStringContainsString('1', $crawler->filter('.c-pill--more:not(.c-pill--all)')->text());
        self::assertStringContainsString('Yes', $crawler->filter('.c-pill.is-active')->text());
        self::assertSame('de', $crawler->filter('input[name="q"]')->attr('value'));
        self::assertSame('1', $crawler->filter('select[name="f[active]"] option[selected]')->attr('value'));
    }

    public function testPanelClearRemovesOnlyItsFilterAndClearAllKeepsTheSort(): void
    {
        $this->product('Desk');
        $this->logIn();

        $crawler = $this->client->request('GET', '/admin/product?sort=price&direction=desc&q=de&f[active]=1&f[price][min]=5');

        $link = (string) $crawler->filter('#core-filter-active-panel .c-filters__actions a')->attr('href');
        parse_str((string) parse_url($link, \PHP_URL_QUERY), $withoutActive);
        self::assertSame(['sort' => 'price', 'direction' => 'desc', 'q' => 'de', 'f' => ['price' => ['min' => '5']]], $withoutActive);
        // A filter not in use has nothing to clear
        self::assertCount(0, $crawler->filter('#core-filter-category-panel .c-filters__actions a'));

        // Clear all keeps the sort only
        self::assertSame('/admin/product?sort=price&direction=desc', $crawler->filter('.c-filters__clear')->attr('href'));
        // The same link at the end of the phone list of every filter
        self::assertSame('/admin/product?sort=price&direction=desc', $crawler->filter('#core-filters-all .c-filters__clear')->attr('href'));
    }

    public function testSortLinksAndPagesKeepTheFilters(): void
    {
        for ($i = 0; $i < 12; ++$i) {
            $this->product('Item ' . $i, 10);
        }
        $this->logIn();

        $crawler = $this->client->request('GET', '/admin/product?f[price][max]=20');

        self::assertStringContainsString('f%5Bprice%5D%5Bmax%5D=20', (string) $crawler->filter('thead a')->first()->attr('href'));
        self::assertStringContainsString('f%5Bprice%5D%5Bmax%5D=20', (string) $crawler->filter('.c-pagination a[rel="next"]')->attr('href'));
    }

    public function testFiltersAreKeptForTheWayBack(): void
    {
        $product = $this->product('Desk');
        $this->logIn();

        $this->client->request('GET', '/admin/product?f[active]=1');
        $crawler = $this->client->request('GET', '/admin/product/' . $product->getId());

        self::assertStringContainsString('f%5Bactive%5D=1', (string) $crawler->filter('a[href^="/admin/product?"]')->attr('href'));
    }
}

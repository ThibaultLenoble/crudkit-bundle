<?php

declare(strict_types=1);

namespace Tlenoble\CoreBundle\Tests\Functional\Crud;

use Tlenoble\CoreBundle\Tests\App\Doctrine\QueryCounter;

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
        // User refresh + rows + count
        self::assertCount(3, QueryCounter::$queries, implode("\n", QueryCounter::$queries));
    }
}

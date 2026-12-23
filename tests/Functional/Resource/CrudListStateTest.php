<?php

declare(strict_types=1);

namespace Tlenoble\CoreBundle\Tests\Functional\Resource;

final class CrudListStateTest extends CrudTestCase
{
    public function testBackLinksReturnToTheListAsItWasLeft(): void
    {
        $product = $this->product('Lamp');
        $this->logIn();

        $this->client->request('GET', '/admin/product?page=2&sort=price&direction=desc&q=lamp&foo=bar');
        $back = '/admin/product?page=2&sort=price&direction=desc&q=lamp';

        $crawler = $this->client->request('GET', '/admin/product/new');
        self::assertSame($back, $crawler->filter('.c-page-header a')->first()->attr('href'));
        self::assertSame($back, $crawler->selectLink('Cancel')->attr('href'));

        $crawler = $this->client->request('GET', '/admin/product/' . $product->getId());
        self::assertSame($back, $crawler->filter('.c-page-header a')->first()->attr('href'));
    }

    public function testDeleteReturnsToTheListAsItWasLeft(): void
    {
        $this->product('Lamp');
        $this->logIn(['ROLE_SUPER_ADMIN']);

        $crawler = $this->client->request('GET', '/admin/product?sort=price&direction=desc');
        $this->client->submit($crawler->filter('dialog.c-modal form')->form());

        self::assertResponseRedirects('/admin/product?sort=price&direction=desc', 303);
    }

    public function testListWithoutParametersForgetsThem(): void
    {
        $this->logIn();

        $this->client->request('GET', '/admin/product?q=lamp');
        $this->client->request('GET', '/admin/product');
        $crawler = $this->client->request('GET', '/admin/product/new');

        self::assertSame('/admin/product', $crawler->filter('.c-page-header a')->first()->attr('href'));
    }

    public function testEachResourceKeepsItsOwnList(): void
    {
        $category = $this->category('Lighting');
        $this->logIn(['ROLE_ADMIN', 'ROLE_EDITOR']);

        $this->client->request('GET', '/admin/product?q=lamp');
        $crawler = $this->client->request('GET', '/admin/category/' . $category->getId());

        self::assertSame('/admin/category', $crawler->filter('.c-page-header a')->first()->attr('href'));
    }
}

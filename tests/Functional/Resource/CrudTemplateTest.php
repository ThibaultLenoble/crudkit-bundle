<?php

declare(strict_types=1);

namespace CrudKit\Bundle\Tests\Functional\Resource;

final class CrudTemplateTest extends CrudTestCase
{
    public function testResourceTemplateOverridesTheItemActions(): void
    {
        $product = $this->product('Lamp');
        $this->logIn(['ROLE_SUPER_ADMIN']);

        $crawler = $this->client->request('GET', '/admin/product/' . $product->getId());

        self::assertResponseIsSuccessful();
        $actions = $crawler->filter('.c-page-header');
        // The added button, and the original ones kept by parent()
        self::assertCount(1, $actions->filter('a.test-duplicate'));
        self::assertCount(1, $actions->filter('a[href$="/edit"]'));
        self::assertCount(1, $actions->filter('form[action$="/delete"]'));
    }
}

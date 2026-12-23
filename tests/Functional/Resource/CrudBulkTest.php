<?php

declare(strict_types=1);

namespace CrudKit\Bundle\Tests\Functional\Resource;

use CrudKit\Bundle\Audit\AuditAction;
use CrudKit\Bundle\Entity\Audit\AuditEntry;
use CrudKit\Bundle\Tests\App\Doctrine\QueryCounter;
use CrudKit\Bundle\Tests\App\Entity\Product;
use Symfony\Component\DomCrawler\Crawler;

final class CrudBulkTest extends CrudTestCase
{
    public function testListOffersOnlyTheBulkActionsOfTheUser(): void
    {
        $this->product('Lamp');
        $this->logIn(['ROLE_ADMIN']);

        $crawler = $this->client->request('GET', '/admin/product');

        self::assertCount(1, $crawler->filter('input[name="ids[]"][form="core-bulk-product"]'));
        // Delete needs ROLE_SUPER_ADMIN on the test resource
        self::assertSame(['edit', 'feature'], $crawler->filter('#core-bulk-product select option')->each(static fn ($option): string => (string) $option->attr('value')));
    }

    public function testListWithoutBulkActionHasNoBoxes(): void
    {
        $this->category('Garden');
        $this->logIn(['ROLE_ADMIN', 'ROLE_EDITOR']);

        $crawler = $this->client->request('GET', '/admin/category');

        self::assertResponseIsSuccessful();
        self::assertCount(0, $crawler->filter('input[name="ids[]"]'));
        self::assertCount(0, $crawler->filter('form[data-core-bulk]'));
    }

    public function testBulkDeleteAsksThenDeletes(): void
    {
        $lamp = $this->id($this->product('Lamp'));
        $desk = $this->id($this->product('Desk'));
        $this->product('Chair');
        $this->logIn(['ROLE_SUPER_ADMIN']);

        $crawler = $this->bulk('delete', [$lamp, $desk]);
        self::assertResponseIsSuccessful();
        self::assertSame(['Lamp', 'Desk'], $crawler->filter('.c-bulk-items li')->each(static fn ($item): string => $item->text()));
        self::assertSame(3, $this->products());

        $this->client->submit($crawler->filter('form[action="/admin/product/bulk"]')->form());

        self::assertResponseRedirects('/admin/product', 303);
        self::assertSame(1, $this->products());
        $this->client->followRedirect();
        self::assertSelectorTextContains('[role=status]', '2 items deleted.');
    }

    public function testBulkDeleteLoadsTheItemsInOneQuery(): void
    {
        $ids = [];
        for ($i = 0; $i < 20; ++$i) {
            $ids[] = $this->id($this->product('Item ' . $i));
        }
        $this->logIn(['ROLE_SUPER_ADMIN']);
        $token = $this->token();

        QueryCounter::reset();
        $this->client->request('POST', '/admin/product/bulk', ['_token' => $token, 'action' => 'delete', 'ids' => $ids, 'confirm' => '1']);

        $selects = array_filter(QueryCounter::$queries, static fn (string $query): bool => str_starts_with($query, 'SELECT'));
        self::assertResponseRedirects('/admin/product', 303);
        // User refresh + the items
        self::assertCount(2, $selects, implode("\n", $selects));
        self::assertSame(0, $this->products());
    }

    public function testBulkActionWithoutTokenIsRefused(): void
    {
        $id = $this->id($this->product('Lamp'));
        $this->logIn(['ROLE_SUPER_ADMIN']);

        $this->client->request('POST', '/admin/product/bulk', ['_token' => 'forged', 'action' => 'delete', 'ids' => [$id], 'confirm' => '1']);

        self::assertResponseStatusCodeSame(403);
        self::assertSame(1, $this->products());
    }

    public function testBulkActionNeedsTheRightOnTheItems(): void
    {
        $id = $this->id($this->product('Lamp'));
        $this->logIn(['ROLE_ADMIN']);

        // Offered to nobody without ROLE_SUPER_ADMIN, refused when sent anyway
        $this->client->request('POST', '/admin/product/bulk', ['_token' => $this->token(), 'action' => 'delete', 'ids' => [$id], 'confirm' => '1']);

        self::assertResponseStatusCodeSame(403);
        self::assertSame(1, $this->products());
    }

    public function testUnknownBulkActionIsRefused(): void
    {
        $id = $this->id($this->product('Lamp'));
        $this->logIn(['ROLE_SUPER_ADMIN']);

        $this->client->request('POST', '/admin/product/bulk', ['_token' => $this->token(), 'action' => 'drop', 'ids' => [$id], 'confirm' => '1']);

        self::assertResponseStatusCodeSame(400);
        self::assertSame(1, $this->products());
    }

    public function testTooManyOrMalformedIdentifiersAreRefused(): void
    {
        $this->product('Lamp');
        $this->logIn(['ROLE_SUPER_ADMIN']);
        $token = $this->token();

        $this->client->request('POST', '/admin/product/bulk', ['_token' => $token, 'action' => 'delete', 'ids' => array_map(strval(...), range(1, 101))]);
        self::assertResponseStatusCodeSame(400);

        $this->client->request('POST', '/admin/product/bulk', ['_token' => $token, 'action' => 'delete', 'ids' => ["1' OR '1'='1"]]);
        self::assertResponseStatusCodeSame(400);
    }

    public function testBulkRouteTakesPostOnly(): void
    {
        $this->logIn(['ROLE_SUPER_ADMIN']);

        $this->client->request('GET', '/admin/product/bulk');

        self::assertResponseStatusCodeSame(405);
    }

    public function testNothingCheckedSendsBackToTheList(): void
    {
        $this->logIn(['ROLE_SUPER_ADMIN']);
        $this->product('Lamp');

        $this->client->request('POST', '/admin/product/bulk', ['_token' => $this->token(), 'action' => 'delete']);

        self::assertResponseRedirects('/admin/product', 303);
    }

    public function testBulkEditChangesOnlyTheCheckedFields(): void
    {
        $garden = $this->category('Garden');
        $kitchen = $this->category('Kitchen');
        $lamp = $this->product('Lamp', 100, $garden);
        $desk = $this->product('Desk', 200, $garden);
        $this->logIn(['ROLE_ADMIN']);

        $crawler = $this->bulk('edit', [$this->id($lamp), $this->id($desk)]);
        self::assertResponseIsSuccessful();
        // The bulkEdit() fields only
        self::assertCount(1, $crawler->filter('[name="product[active]"]'));
        self::assertCount(1, $crawler->filter('[name="product[category]"]'));
        self::assertCount(0, $crawler->filter('[name="product[name]"]'));
        self::assertCount(0, $crawler->filter('[name="product[price]"]'));

        $values = $crawler->selectButton('Apply')->form()->getPhpValues();
        $values['apply'] = ['active'];
        // Box unchecked: active becomes false; the category is not checked, so it stays
        $values['product'] = ['category' => (string) $kitchen->getId(), '_token' => $this->formToken($values)];
        $this->client->request('POST', '/admin/product/bulk', $values);

        self::assertResponseRedirects('/admin/product', 303);
        foreach ([$lamp, $desk] as $product) {
            $product = $this->reload($product);
            self::assertFalse($product->isActive());
            self::assertSame('Garden', $product->getCategory()?->getName());
        }
        $this->client->followRedirect();
        self::assertSelectorTextContains('[role=status]', '2 items updated.');

        $updates = $this->entityManager()->getRepository(AuditEntry::class)->findBy(['entityType' => 'product', 'action' => AuditAction::Update]);
        self::assertCount(2, $updates);
    }

    public function testRefusedBulkEditLeavesNothingToSave(): void
    {
        $free = $this->product('Sample', 0)->setActive(false);
        $paid = $this->product('Desk', 200)->setActive(false);
        $this->entityManager()->flush();
        $this->logIn(['ROLE_ADMIN']);

        $crawler = $this->bulk('edit', [$this->id($free), $this->id($paid)]);
        $values = $crawler->selectButton('Apply')->form()->getPhpValues();
        $values['apply'] = ['active'];
        $values['product'] = ['active' => '1', '_token' => $this->formToken($values)];
        $this->client->request('POST', '/admin/product/bulk', $values);

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('main', 'An active product needs a price.');
        // A later flush of the same request (a listener, say) must not save the refused values
        $this->entityManager()->flush();
        self::assertFalse($this->reload($free)->isActive());
        self::assertFalse($this->reload($paid)->isActive());
    }

    public function testBulkEditCannotReachAFieldOutsideTheList(): void
    {
        $lamp = $this->product('Lamp');
        $this->logIn(['ROLE_ADMIN']);

        $crawler = $this->bulk('edit', [$this->id($lamp)]);
        $values = $crawler->selectButton('Apply')->form()->getPhpValues();
        $values['apply'] = ['active', 'name'];
        $values['product'] = ['name' => 'Hacked', 'active' => '1', '_token' => $this->formToken($values)];
        $this->client->request('POST', '/admin/product/bulk', $values);

        self::assertResponseStatusCodeSame(422);
        self::assertSame('Lamp', $this->reload($lamp)->getName());
    }

    public function testBulkEditNeedsACheckedField(): void
    {
        $lamp = $this->product('Lamp');
        $this->logIn(['ROLE_ADMIN']);

        $crawler = $this->bulk('edit', [$this->id($lamp)]);
        $this->client->submit($crawler->selectButton('Apply')->form());

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('.c-card', 'Check at least one field to change.');
        self::assertTrue($this->reload($lamp)->isActive());
    }

    public function testBulkEditWithoutTheFormTokenIsRefused(): void
    {
        $lamp = $this->product('Lamp');
        $this->logIn(['ROLE_ADMIN']);

        $this->client->request('POST', '/admin/product/bulk', [
            '_token' => $this->token(),
            'action' => 'edit',
            'ids' => [$this->id($lamp)],
            'apply' => ['active'],
            'product' => ['_token' => 'forged'],
        ]);

        self::assertResponseStatusCodeSame(422);
        self::assertTrue($this->reload($lamp)->isActive());
    }

    public function testApplicationBulkActionRunsAfterConfirmation(): void
    {
        $lamp = $this->product('Lamp');
        $desk = $this->product('Desk');
        $this->logIn(['ROLE_ADMIN']);

        $crawler = $this->bulk('feature', [$this->id($lamp)]);
        self::assertResponseIsSuccessful();
        self::assertFalse($this->reload($lamp)->isFeatured());

        $this->client->submit($crawler->filter('form[action="/admin/product/bulk"]')->form());

        self::assertResponseRedirects('/admin/product', 303);
        self::assertTrue($this->reload($lamp)->isFeatured());
        self::assertFalse($this->reload($desk)->isFeatured());
    }

    /**
     * @param list<string> $ids
     */
    private function bulk(string $action, array $ids): Crawler
    {
        return $this->client->request('POST', '/admin/product/bulk', ['_token' => $this->token(), 'action' => $action, 'ids' => $ids]);
    }

    /**
     * @param array<mixed> $values of the bulk edit form
     */
    private function formToken(array $values): string
    {
        $product = $values['product'] ?? null;
        self::assertIsArray($product);
        self::assertIsString($product['_token'] ?? null);

        return $product['_token'];
    }

    private function token(): string
    {
        $crawler = $this->client->request('GET', '/admin/product');

        return (string) $crawler->filter('#core-bulk-product input[name="_token"]')->attr('value');
    }

    private function id(Product $product): string
    {
        return (string) $product->getId();
    }

    private function products(): int
    {
        $this->entityManager()->clear();

        return $this->entityManager()->getRepository(Product::class)->count();
    }

    private function reload(Product $product): Product
    {
        $this->entityManager()->clear();

        return $this->entityManager()->find(Product::class, $product->getId()) ?? throw new \LogicException('Product gone.');
    }
}

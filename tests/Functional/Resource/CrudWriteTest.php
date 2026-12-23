<?php

declare(strict_types=1);

namespace Tlenoble\CoreBundle\Tests\Functional\Resource;

use Tlenoble\CoreBundle\Tests\App\Entity\Product;

final class CrudWriteTest extends CrudTestCase
{
    public function testItemIsCreatedThroughTheForm(): void
    {
        $category = $this->category('Lighting');
        $this->logIn();

        $this->client->request('GET', '/admin/product/new');
        $this->client->submitForm('Save', [
            'product[name]' => 'Lamp',
            'product[price]' => '2500',
            'product[category]' => (string) $category->getId(),
        ]);

        self::assertResponseStatusCodeSame(303);
        $this->client->followRedirect();
        self::assertSelectorTextContains('[role=status]', 'Created.');
        self::assertSelectorTextContains('dl', 'Lamp');
        self::assertSelectorTextContains('dl', 'Lighting');
    }

    public function testInvalidSubmissionIsRefusedWith422(): void
    {
        $this->logIn();

        $this->client->request('GET', '/admin/product/new');
        $this->client->submitForm('Save', ['product[name]' => '', 'product[price]' => '-5']);

        self::assertResponseStatusCodeSame(422);
        self::assertSame(0, $this->entityManager()->getRepository(Product::class)->count([]));
    }

    public function testFieldOutsideTheFormCannotBeSet(): void
    {
        $this->logIn();
        $crawler = $this->client->request('GET', '/admin/product/new');
        $token = (string) $crawler->filter('input[name="product[_token]"]')->attr('value');

        $this->client->request('POST', '/admin/product/new', ['product' => [
            'name' => 'Lamp',
            'price' => '10',
            'featured' => '1',
            '_token' => $token,
        ]]);

        self::assertResponseStatusCodeSame(422);
        self::assertSame(0, $this->entityManager()->getRepository(Product::class)->count([]));
    }

    public function testSubmissionWithoutCsrfTokenIsRefused(): void
    {
        $this->logIn();

        $this->client->request('POST', '/admin/product/new', ['product' => ['name' => 'Lamp', 'price' => '10']]);

        self::assertResponseStatusCodeSame(422);
        self::assertSame(0, $this->entityManager()->getRepository(Product::class)->count([]));
    }

    public function testItemIsEdited(): void
    {
        $id = (string) $this->product('Lamp', 100)->getId();
        $this->logIn();

        $this->client->request('GET', '/admin/product/' . $id . '/edit');
        $this->client->submitForm('Save', ['product[price]' => '150']);

        // ->redirectAfter(edit: Action::Index) of the test resource
        self::assertResponseRedirects('/admin/product', 303);
        $this->entityManager()->clear();
        self::assertSame(150, $this->entityManager()->find(Product::class, $id)?->getPrice());
    }

    public function testItemIsDeletedWithItsToken(): void
    {
        $id = (string) $this->product('Lamp')->getId();
        $this->logIn(['ROLE_SUPER_ADMIN']);

        $crawler = $this->client->request('GET', '/admin/product/' . $id);
        // The Delete button opens the confirmation modal holding the form
        $this->client->submit($crawler->filter('dialog.c-modal form')->form());

        self::assertResponseRedirects('/admin/product', 303);
        $this->entityManager()->clear();
        self::assertNull($this->entityManager()->find(Product::class, $id));
    }
}

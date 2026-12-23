<?php

declare(strict_types=1);

namespace Tlenoble\CoreBundle\Tests\Functional\Resource;

use Tlenoble\CoreBundle\Tests\App\Entity\Product;

final class AutocompleteTest extends CrudTestCase
{
    private const string URL = '/admin/autocomplete/product/category';

    public function testItemsAreFoundByTheirLabel(): void
    {
        $garden = $this->category('Garden');
        $this->category('Office');
        $garage = $this->category('Garage');
        $this->logIn();

        $data = $this->get(self::URL . '?q=GAR');

        self::assertResponseIsSuccessful();
        self::assertSame(['items' => [
            ['id' => (string) $garage->getId(), 'label' => 'Garage'],
            ['id' => (string) $garden->getId(), 'label' => 'Garden'],
        ], 'more' => false], $data);
        self::assertStringContainsString('no-store', (string) $this->client->getResponse()->headers->get('Cache-Control'));
    }

    public function testResultsAreBoundedAndWildcardsLiteral(): void
    {
        for ($i = 0; $i < 25; ++$i) {
            $this->category(\sprintf('Item %02d', $i));
        }
        $this->category('50% off');
        $this->logIn();

        $data = $this->get(self::URL . '?q=item');
        self::assertCount(20, (array) ($data['items'] ?? null));
        self::assertTrue($data['more'] ?? null);

        $data = $this->get(self::URL . '?q=' . rawurlencode('%'));
        self::assertSame(['50% off'], array_column((array) ($data['items'] ?? null), 'label'));
    }

    public function testAnonymousCallerIsSentToTheLogin(): void
    {
        $this->client->request('GET', self::URL . '?q=a');

        self::assertResponseRedirects('/admin/login');
    }

    public function testCallerOutsideTheBackOfficeIsRefused(): void
    {
        $this->logIn(['ROLE_EDITOR']);
        $this->client->request('GET', self::URL . '?q=a');

        self::assertResponseStatusCodeSame(403);
    }

    public function testOnlyDeclaredAssociationsAnswer(): void
    {
        $this->logIn();

        // Not searchable, not an association, unknown resource, malformed names
        $urls = [
            '/admin/autocomplete/product/name',
            '/admin/autocomplete/product/featured',
            '/admin/autocomplete/nothing/category',
            '/admin/autocomplete/product/cat%27egory',
            '/admin/autocomplete/Product/category',
        ];
        foreach ($urls as $url) {
            $this->client->request('GET', $url);
            self::assertResponseStatusCodeSame(404, $url);
        }
    }

    public function testStateChangingMethodsAreRefused(): void
    {
        $this->logIn();
        $this->client->request('POST', self::URL);

        self::assertResponseStatusCodeSame(405);
    }

    public function testRequestsAreRateLimitedPerUser(): void
    {
        $this->client->disableReboot();
        $this->logIn();

        for ($i = 0; $i < 15; ++$i) {
            $this->client->request('GET', self::URL . '?q=a');
            self::assertResponseIsSuccessful();
        }
        $this->client->request('GET', self::URL . '?q=a');

        self::assertResponseStatusCodeSame(429);
    }

    public function testFormFieldSavesTheChosenItem(): void
    {
        $office = $this->category('Office');
        $product = $this->product('Lamp');
        $this->logIn();

        $crawler = $this->client->request('GET', '/admin/product/' . $product->getId() . '/edit');
        $select = $crawler->filter('select[data-core-autocomplete="' . self::URL . '"]');
        self::assertCount(1, $select);
        self::assertSame((string) $office->getId(), $select->filter('option')->eq(1)->attr('value'));

        $form = $crawler->filter('form.c-form')->form();
        $form['product[category]'] = (string) $office->getId();
        $this->client->submit($form);
        self::assertResponseRedirects();

        $this->entityManager()->clear();
        self::assertSame('Office', $this->entityManager()->find(Product::class, $product->getId())?->getCategory()?->getName());
    }

    public function testFormFieldRefusesAnUnknownItem(): void
    {
        $product = $this->product('Lamp');
        $this->logIn();

        $crawler = $this->client->request('GET', '/admin/product/' . $product->getId() . '/edit');
        $form = $crawler->filter('form.c-form')->form();
        $values = $form->getPhpValues();
        self::assertIsArray($values['product'] ?? null);
        foreach (['01890a5d-ac96-774b-bcce-b302099a8057', 'not-a-uuid', "1' OR '1'='1"] as $id) {
            $values['product']['category'] = $id;
            $this->client->request('POST', $form->getUri(), $values);

            self::assertResponseStatusCodeSame(422, $id);
        }
    }

    public function testListFilterIsSearchable(): void
    {
        $this->product('Lamp', category: $this->category('Office'));
        $this->logIn();

        $crawler = $this->client->request('GET', '/admin/product');

        self::assertCount(1, $crawler->filter('select[name="f[category][]"][data-core-autocomplete="' . self::URL . '"][data-complete]'));
    }

    /**
     * @return array<mixed>
     */
    private function get(string $url): array
    {
        $this->client->request('GET', $url);
        $data = json_decode((string) $this->client->getResponse()->getContent(), true);

        return \is_array($data) ? $data : [];
    }
}

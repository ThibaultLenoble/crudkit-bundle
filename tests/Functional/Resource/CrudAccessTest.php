<?php

declare(strict_types=1);

namespace Tlenoble\CoreBundle\Tests\Functional\Resource;

use PHPUnit\Framework\Attributes\DataProvider;
use Tlenoble\CoreBundle\Tests\App\Entity\Product;

/**
 * Every refusal of the CRUD: deny by default, roles per action, CSRF, malformed identifiers.
 */
final class CrudAccessTest extends CrudTestCase
{
    /**
     * @return iterable<string, array{string, string}>
     */
    public static function pages(): iterable
    {
        yield 'list' => ['GET', '/admin/product'];
        yield 'creation form' => ['GET', '/admin/product/new'];
        yield 'detail' => ['GET', '/admin/product/{id}'];
        yield 'edition form' => ['GET', '/admin/product/{id}/edit'];
        yield 'deletion' => ['POST', '/admin/product/{id}/delete'];
    }

    #[DataProvider('pages')]
    public function testAnonymousVisitorIsSentToTheLogin(string $method, string $url): void
    {
        $this->client->request($method, str_replace('{id}', (string) $this->product('Lamp')->getId(), $url));

        self::assertResponseRedirects('http://localhost/admin/login');
    }

    #[DataProvider('pages')]
    public function testUserWithoutTheRoleIsForbidden(string $method, string $url): void
    {
        $id = (string) $this->product('Lamp')->getId();
        $this->logIn(['ROLE_USER']);

        $this->client->request($method, str_replace('{id}', $id, $url));

        self::assertResponseStatusCodeSame(403);
    }

    public function testDeletionNeedsItsOwnRole(): void
    {
        $product = $this->product('Lamp');
        $id = (string) $product->getId();
        $this->logIn(['ROLE_ADMIN']);

        $crawler = $this->client->request('GET', '/admin/product/' . $id);
        self::assertCount(0, $crawler->filter('form[action$="/delete"]'), 'No delete button without the role');

        $this->client->request('POST', '/admin/product/' . $id . '/delete', ['_token' => 'whatever']);
        self::assertResponseStatusCodeSame(403);
    }

    public function testDeletionWithoutValidCsrfTokenIsRefused(): void
    {
        $id = (string) $this->product('Lamp')->getId();
        $this->logIn(['ROLE_SUPER_ADMIN']);

        $this->client->request('POST', '/admin/product/' . $id . '/delete', ['_token' => 'forged']);

        self::assertResponseStatusCodeSame(403);
        $this->entityManager()->clear();
        self::assertNotNull($this->entityManager()->find(Product::class, $id));
    }

    public function testDeletionThroughGetIsNotAllowed(): void
    {
        $id = (string) $this->product('Lamp')->getId();
        $this->logIn(['ROLE_SUPER_ADMIN']);

        $this->client->request('GET', '/admin/product/' . $id . '/delete');

        self::assertResponseStatusCodeSame(405);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function badIdentifiers(): iterable
    {
        yield 'unknown UUID' => ['01939f1a-0000-7000-8000-000000000000'];
        yield 'not a UUID nor a number' => ["1' OR '1'='1"];
        yield 'zero' => ['0'];
        yield 'number on a UUID entity' => ['42'];
    }

    #[DataProvider('badIdentifiers')]
    public function testBadIdentifierIsNotFound(string $id): void
    {
        $this->logIn();

        $this->client->request('GET', '/admin/product/' . rawurlencode($id));

        self::assertResponseStatusCodeSame(404);
    }

    public function testDisabledActionHasNoRoute(): void
    {
        $this->logIn();

        $this->client->request('GET', '/admin/category/new');

        // "new" is read as an identifier, which does not match the UUID requirement
        self::assertResponseStatusCodeSame(404);
    }

    public function testRoleHierarchyIsHonoured(): void
    {
        $this->category('Tools');
        $this->logIn(['ROLE_ADMIN']);

        $this->client->request('GET', '/admin/category');

        self::assertResponseIsSuccessful();
        self::assertSame(['Tools'], $this->column(0));
    }

    public function testBackOfficePagesAreNeverStored(): void
    {
        $this->logIn();

        $this->client->request('GET', '/admin/product');

        self::assertStringContainsString('no-store', (string) $this->client->getResponse()->headers->get('Cache-Control'));
    }
}

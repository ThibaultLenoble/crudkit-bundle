<?php

declare(strict_types=1);

namespace Tlenoble\CoreBundle\Tests\Functional\Interface;

use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Tlenoble\CoreBundle\Tests\App\Entity\User;

final class ApiDocsTest extends WebTestCase
{
    private KernelBrowser $client;

    protected function setUp(): void
    {
        $this->client = self::createClient();
    }

    public function testAnonymousVisitorIsSentToTheLogin(): void
    {
        $this->client->request('GET', '/admin/api-docs');

        self::assertResponseRedirects('/admin/login');
    }

    public function testUserWithoutTheApiRoleIsRefused(): void
    {
        $this->logIn(['ROLE_ADMIN']);

        $crawler = $this->client->request('GET', '/admin/');
        self::assertCount(0, $crawler->filter('.c-menu a[href="/admin/api-docs"]'));

        $this->client->request('GET', '/admin/api-docs');
        self::assertResponseStatusCodeSame(403);
        $this->client->request('GET', '/admin/api-docs/openapi.json');
        self::assertResponseStatusCodeSame(403);
    }

    public function testPageListsOnlyTheOperationsOfTheUser(): void
    {
        // Deleting a product is for super admins in the tests kernel
        $this->logIn(['ROLE_ADMIN', 'ROLE_API']);

        $crawler = $this->client->request('GET', '/admin/');
        self::assertCount(1, $crawler->filter('.c-menu a[href="/admin/api-docs"]'));

        $crawler = $this->client->request('GET', '/admin/api-docs');
        self::assertResponseIsSuccessful();
        self::assertTrue($this->client->getResponse()->headers->hasCacheControlDirective('no-store'));
        self::assertCount(1, $crawler->filter('[data-operation="GET /admin/api/product"]'));
        self::assertCount(1, $crawler->filter('[data-operation="PATCH /admin/api/product/{id}"]'));
        self::assertCount(0, $crawler->filter('[data-operation^="DELETE"]'));
        // Fields: name is in the list, the item and the input
        self::assertContains('name', $crawler->filter('.c-api-fields td:first-child code')->each(static fn ($cell): string => $cell->text()));
        // Category has no API
        self::assertCount(0, $crawler->filter('#api-category'));
    }

    public function testSuperAdminSeesEveryOperation(): void
    {
        $this->logIn(['ROLE_SUPER_ADMIN']);

        $crawler = $this->client->request('GET', '/admin/api-docs');

        self::assertCount(1, $crawler->filter('[data-operation="DELETE /admin/api/product/{id}"]'));
    }

    public function testDownloadedDocumentIsFilteredToo(): void
    {
        $this->logIn(['ROLE_ADMIN', 'ROLE_API']);

        $this->client->request('GET', '/admin/api-docs/openapi.json');

        self::assertResponseIsSuccessful();
        $document = json_decode((string) $this->client->getResponse()->getContent(), true, flags: \JSON_THROW_ON_ERROR);
        self::assertIsArray($document);
        self::assertIsArray($document['paths'] ?? null);
        self::assertArrayHasKey('/admin/api/product', $document['paths']);
        self::assertIsArray($document['paths']['/admin/api/product/{id}'] ?? null);
        self::assertArrayNotHasKey('delete', $document['paths']['/admin/api/product/{id}']);
    }

    /**
     * @param list<string> $roles
     */
    private function logIn(array $roles): void
    {
        $entityManager = self::getContainer()->get(EntityManagerInterface::class);
        self::assertInstanceOf(EntityManagerInterface::class, $entityManager);
        $user = new User()->setEmail(bin2hex(random_bytes(5)) . '@example.com')->setRoles($roles)->setPassword('not-used');
        $entityManager->persist($user);
        $entityManager->flush();
        $this->client->loginUser($user);
    }
}

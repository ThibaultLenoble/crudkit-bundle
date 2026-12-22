<?php

declare(strict_types=1);

namespace Tlenoble\CoreBundle\Tests\Functional\Api;

use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Tlenoble\CoreBundle\Api\ApiTokenManager;
use Tlenoble\CoreBundle\Tests\App\Entity\Category;
use Tlenoble\CoreBundle\Tests\App\Entity\Product;
use Tlenoble\CoreBundle\Tests\App\Entity\User;
use Tlenoble\CoreBundle\User\UserManager;

final class ApiTest extends WebTestCase
{
    private KernelBrowser $client;

    protected function setUp(): void
    {
        $this->client = self::createClient();
    }

    /**
     * @return iterable<string, array{?string}>
     */
    public static function badTokens(): iterable
    {
        yield 'no token' => [null];
        yield 'unknown token' => ['core_' . str_repeat('a', 43)];
        yield 'malformed token' => ["' OR 1=1 --"];
    }

    #[DataProvider('badTokens')]
    public function testRequestWithoutValidTokenIsUnauthorized(?string $token): void
    {
        $this->call('GET', '/admin/api/product', token: $token);

        self::assertResponseStatusCodeSame(401);
    }

    public function testExpiredTokenIsUnauthorized(): void
    {
        $token = $this->token(['ROLE_ADMIN', 'ROLE_API'], new \DateTimeImmutable('-1 minute'));

        $this->call('GET', '/admin/api/product', token: $token);

        self::assertResponseStatusCodeSame(401);
    }

    public function testTokenOfADisabledUserIsUnauthorized(): void
    {
        $token = $this->token(['ROLE_ADMIN', 'ROLE_API'], disabled: true);

        $this->call('GET', '/admin/api/product', token: $token);

        self::assertResponseStatusCodeSame(401);
    }

    public function testSessionCookieDoesNotOpenTheApi(): void
    {
        // A real browser session (loginUser() would keep the token in memory between requests)
        $manager = self::getContainer()->get(UserManager::class);
        self::assertInstanceOf(UserManager::class, $manager);
        $manager->create('browser@example.com', 'correct horse battery staple 42', ['ROLE_ADMIN']);
        $this->client->request('GET', '/admin/login');
        $this->client->submitForm('Log in', ['_username' => 'browser@example.com', '_password' => 'correct horse battery staple 42']);
        self::assertResponseRedirects('http://localhost/admin/');

        $this->call('GET', '/admin/api/product', token: null);

        self::assertResponseStatusCodeSame(401);
    }

    public function testTokenWithoutTheApiRoleIsForbidden(): void
    {
        $token = $this->token(['ROLE_ADMIN']);

        $this->call('GET', '/admin/api/product', token: $token);
        self::assertResponseStatusCodeSame(403);

        $this->call('GET', '/admin/api/openapi.json', token: $token);
        self::assertResponseStatusCodeSame(403);
    }

    public function testOpenApiNeedsAToken(): void
    {
        $this->call('GET', '/admin/api/openapi.json');

        self::assertResponseStatusCodeSame(401);
    }

    public function testOpenApiShowsOnlyWhatTheCallerMayDo(): void
    {
        $admin = $this->call('GET', '/admin/api/openapi.json', token: $this->token(['ROLE_ADMIN', 'ROLE_API']));
        self::assertResponseIsSuccessful();
        self::assertSame('3.1.0', $this->field($admin, 'openapi'));
        $paths = $this->field($admin, 'paths');
        self::assertIsArray($paths);
        self::assertSame(['/admin/api/product', '/admin/api/product/{id}', '/admin/api/autocomplete/product/category'], array_keys($paths));
        $item = $this->field($paths, '/admin/api/product/{id}');
        self::assertIsArray($item);
        // Deleting a product needs ROLE_SUPER_ADMIN: not described to an admin
        self::assertSame(['get', 'patch'], array_keys($item));
        // Category has no API: never described
        self::assertArrayNotHasKey('/admin/api/category', $paths);

        $superAdmin = $this->call('GET', '/admin/api/openapi.json', token: $this->token(['ROLE_SUPER_ADMIN', 'ROLE_API']));
        $paths = $this->field($superAdmin, 'paths');
        self::assertIsArray($paths);
        $item = $this->field($paths, '/admin/api/product/{id}');
        self::assertIsArray($item);
        self::assertSame(['get', 'patch', 'delete'], array_keys($item));
    }

    public function testOpenApiOfACallerWithoutResourceRightsIsEmpty(): void
    {
        $data = $this->call('GET', '/admin/api/openapi.json', token: $this->token(['ROLE_EDITOR', 'ROLE_API']));

        self::assertResponseIsSuccessful();
        self::assertSame([], $this->field($data, 'paths'));
        $components = $this->field($data, 'components');
        self::assertIsArray($components);
        $schemas = $this->field($components, 'schemas');
        self::assertIsArray($schemas);
        self::assertSame(['Problem'], array_keys($schemas));
    }

    public function testInputSchemaListsOnlyTheFormFields(): void
    {
        $data = $this->call('GET', '/admin/api/openapi.json', token: $this->token(['ROLE_ADMIN', 'ROLE_API']));
        $components = $this->field($data, 'components');
        self::assertIsArray($components);
        $schemas = $this->field($components, 'schemas');
        self::assertIsArray($schemas);
        $input = $this->field($schemas, 'ProductInput');
        self::assertIsArray($input);
        $properties = $this->field($input, 'properties');
        self::assertIsArray($properties);

        self::assertArrayNotHasKey('featured', $properties);
        self::assertFalse($this->field($input, 'additionalProperties'));
    }

    public function testListReturnsOnlyTheListedFields(): void
    {
        $this->product('Lamp', 100);
        $token = $this->token(['ROLE_ADMIN', 'ROLE_API']);

        $data = $this->call('GET', '/admin/api/product', token: $token);

        self::assertResponseIsSuccessful();
        self::assertSame(1, $this->field($data, 'total'));
        $items = $this->field($data, 'items');
        self::assertIsArray($items);
        $first = $this->field($items, 0);
        self::assertIsArray($first);
        self::assertSame(['id', 'name', 'price', 'active', 'category_name'], array_keys($first));
        self::assertSame('Lamp', $this->field($first, 'name'));
        self::assertStringContainsString('no-store', (string) $this->client->getResponse()->headers->get('Cache-Control'));
    }

    public function testApiPageSizeIsBounded(): void
    {
        for ($i = 0; $i < 30; ++$i) {
            $this->product('Item ' . $i);
        }
        $token = $this->token(['ROLE_ADMIN', 'ROLE_API']);

        self::assertSame(25, $this->field($this->call('GET', '/admin/api/product?perPage=25', token: $token), 'perPage'));
        self::assertSame(10, $this->field($this->call('GET', '/admin/api/product?perPage=5000', token: $token), 'perPage'));
    }

    public function testListIsFilteredAndItsFiltersDescribed(): void
    {
        $this->product('Cheap', 10);
        $this->product('Dear', 900);
        $token = $this->token(['ROLE_ADMIN', 'ROLE_API']);

        $data = $this->call('GET', '/admin/api/product?f[price][max]=100&f[featured]=1', token: $token);
        self::assertSame(1, $this->field($data, 'total'));

        $document = (string) json_encode($this->call('GET', '/admin/api/openapi.json', token: $token));
        foreach (['f[price][min]', 'f[price][max]', 'f[active]', 'f[category][]'] as $parameter) {
            self::assertStringContainsString('"' . $parameter . '"', $document);
        }
        self::assertStringNotContainsString('f[featured]', $document);
    }

    public function testAutocompleteNeedsATokenAndAnApiResource(): void
    {
        $this->entityManager()->persist(new Category('Garden'));
        $this->entityManager()->flush();

        $this->call('GET', '/admin/api/autocomplete/product/category?q=gar');
        self::assertResponseStatusCodeSame(401);

        $data = $this->call('GET', '/admin/api/autocomplete/product/category?q=gar', token: $this->token(['ROLE_ADMIN', 'ROLE_API']));
        self::assertResponseIsSuccessful();
        self::assertSame(['Garden'], array_column((array) $this->field($data, 'items'), 'label'));

        // A token without the API role, a resource without API, an association that is not searchable
        $this->call('GET', '/admin/api/autocomplete/product/category', token: $this->token(['ROLE_ADMIN']));
        self::assertResponseStatusCodeSame(403);
        $this->call('GET', '/admin/api/autocomplete/category/name', token: $this->token(['ROLE_ADMIN', 'ROLE_API']));
        self::assertResponseStatusCodeSame(404);
        $this->call('GET', '/admin/api/autocomplete/product/name', token: $this->token(['ROLE_ADMIN', 'ROLE_API']));
        self::assertResponseStatusCodeSame(404);
    }

    public function testItemIsCreatedWithValidation(): void
    {
        $token = $this->token(['ROLE_ADMIN', 'ROLE_API']);

        $created = $this->call('POST', '/admin/api/product', ['name' => 'Desk', 'price' => 300, 'active' => true], $token);

        self::assertResponseStatusCodeSame(201);
        self::assertSame('Desk', $this->field($created, 'name'));
        self::assertSame(300, $this->field($created, 'price'));
        $id = $this->field($created, 'id');
        self::assertIsString($id);
        self::assertResponseHeaderSame('Location', '/admin/api/product/' . $id);
    }

    public function testInvalidPayloadGetsTheViolations(): void
    {
        $token = $this->token(['ROLE_ADMIN', 'ROLE_API']);

        $problem = $this->call('POST', '/admin/api/product', ['name' => '', 'price' => -1], $token);

        self::assertResponseStatusCodeSame(422);
        self::assertResponseHeaderSame('Content-Type', 'application/problem+json');
        $violations = $this->field($problem, 'violations');
        self::assertIsArray($violations);
        self::assertNotEmpty($violations);
    }

    public function testFieldOutsideTheFormIsRefused(): void
    {
        $token = $this->token(['ROLE_ADMIN', 'ROLE_API']);

        $this->call('POST', '/admin/api/product', ['name' => 'Desk', 'price' => 1, 'featured' => true], $token);

        self::assertResponseStatusCodeSame(422);
        self::assertSame(0, $this->entityManager()->getRepository(Product::class)->count([]));
    }

    public function testAssociationIsSetByItsIdentifier(): void
    {
        $category = new Category('Garden');
        $this->entityManager()->persist($category);
        $this->entityManager()->flush();
        $id = (string) $this->product('Lamp', 100)->getId();
        $token = $this->token(['ROLE_ADMIN', 'ROLE_API']);

        $data = $this->call('PATCH', '/admin/api/product/' . $id, ['category' => (string) $category->getId()], $token);
        self::assertResponseIsSuccessful();
        self::assertSame('Garden', $this->field($data, 'category_name'));

        $this->call('PATCH', '/admin/api/product/' . $id, ['category' => '01890a5d-ac96-774b-bcce-b302099a8057'], $token);
        self::assertResponseStatusCodeSame(422);
    }

    public function testPatchKeepsTheMissingFields(): void
    {
        $id = (string) $this->product('Lamp', 100)->getId();
        $token = $this->token(['ROLE_ADMIN', 'ROLE_API']);

        $data = $this->call('PATCH', '/admin/api/product/' . $id, ['price' => 150], $token);

        self::assertResponseIsSuccessful();
        self::assertSame(['Lamp', 150], [$this->field($data, 'name'), $this->field($data, 'price')]);
    }

    public function testDeletionNeedsItsRole(): void
    {
        $id = (string) $this->product('Lamp')->getId();

        $problem = $this->call('DELETE', '/admin/api/product/' . $id, token: $this->token(['ROLE_ADMIN', 'ROLE_API']));
        self::assertResponseStatusCodeSame(403);
        self::assertSame(403, $this->field($problem, 'status'));

        $this->call('DELETE', '/admin/api/product/' . $id, token: $this->token(['ROLE_SUPER_ADMIN', 'ROLE_API']));
        self::assertResponseStatusCodeSame(204);
    }

    public function testResourceWithoutApiHasNoRoute(): void
    {
        $this->call('GET', '/admin/api/category', token: $this->token(['ROLE_ADMIN', 'ROLE_API']));

        self::assertResponseStatusCodeSame(404);
    }

    public function testWrongContentTypeIsRefused(): void
    {
        $token = $this->token(['ROLE_ADMIN', 'ROLE_API']);

        $this->client->request('POST', '/admin/api/product', ['name' => 'Desk'], server: ['HTTP_AUTHORIZATION' => 'Bearer ' . $token]);

        self::assertResponseStatusCodeSame(415);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function badBodies(): iterable
    {
        yield 'malformed' => ['{"name":'];
        yield 'list instead of object' => ['["Desk"]'];
        yield 'too deep' => [str_repeat('{"a":', 40) . '1' . str_repeat('}', 40)];
    }

    #[DataProvider('badBodies')]
    public function testBadJsonIsRefused(string $body): void
    {
        $token = $this->token(['ROLE_ADMIN', 'ROLE_API']);

        $this->client->request('POST', '/admin/api/product', server: ['HTTP_AUTHORIZATION' => 'Bearer ' . $token, 'CONTENT_TYPE' => 'application/json'], content: $body);

        self::assertResponseStatusCodeSame(400);
    }

    public function testRequestsAreRateLimitedPerUser(): void
    {
        $this->client->disableReboot();
        $token = $this->token(['ROLE_ADMIN', 'ROLE_API']);

        $statuses = [];
        for ($i = 0; $i < 31; ++$i) {
            $this->call('GET', '/admin/api/product', token: $token);
            $statuses[] = $this->client->getResponse()->getStatusCode();
        }

        self::assertSame(200, $statuses[29] ?? null);
        self::assertSame(429, $statuses[30] ?? null);
        self::assertResponseHasHeader('Retry-After');
    }

    /**
     * @param array<string, mixed>|null $body
     *
     * @return array<mixed>
     */
    private function call(string $method, string $url, ?array $body = null, ?string $token = null): array
    {
        $server = ['HTTP_ACCEPT' => 'application/json'];
        if (null !== $token) {
            $server['HTTP_AUTHORIZATION'] = 'Bearer ' . $token;
        }
        if (null !== $body) {
            $server['CONTENT_TYPE'] = 'application/json';
        }

        $this->client->request($method, $url, server: $server, content: null === $body ? null : json_encode($body, \JSON_THROW_ON_ERROR));
        $content = (string) $this->client->getResponse()->getContent();
        $decoded = '' === $content ? [] : json_decode($content, true);

        return \is_array($decoded) ? $decoded : [];
    }

    /**
     * @param array<mixed> $data
     */
    private function field(array $data, int|string $key): mixed
    {
        self::assertArrayHasKey($key, $data);

        return $data[$key];
    }

    /**
     * @param list<string> $roles
     */
    private function token(array $roles, ?\DateTimeImmutable $expiresAt = null, bool $disabled = false): string
    {
        $user = $this->user($roles)->setEnabled(!$disabled);
        $this->entityManager()->flush();

        $manager = self::getContainer()->get(ApiTokenManager::class);
        self::assertInstanceOf(ApiTokenManager::class, $manager);

        return $manager->create($user, 'tests', $expiresAt)[1];
    }

    /**
     * @param list<string> $roles
     */
    private function user(array $roles): User
    {
        $user = new User()->setEmail(bin2hex(random_bytes(4)) . '@example.com')->setRoles($roles)->setPassword('not-used');
        $this->entityManager()->persist($user);
        $this->entityManager()->flush();

        return $user;
    }

    private function product(string $name, int $price = 100): Product
    {
        $product = new Product()->setName($name)->setPrice($price);
        $this->entityManager()->persist($product);
        $this->entityManager()->flush();

        return $product;
    }

    private function entityManager(): EntityManagerInterface
    {
        $entityManager = self::getContainer()->get(EntityManagerInterface::class);
        self::assertInstanceOf(EntityManagerInterface::class, $entityManager);

        return $entityManager;
    }
}

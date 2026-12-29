<?php

declare(strict_types=1);

namespace CrudKit\Bundle\Tests\Functional\Api;

use CrudKit\Bundle\Entity\Access\Role;
use CrudKit\Bundle\Tests\App\Entity\Product;
use PHPUnit\Framework\Attributes\DataProvider;

final class ApiSecurityTest extends HeadlessApiTestCase
{
    private const string UNKNOWN_ID = '01890a5d-ac96-774b-bcce-b302099a8057';

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function calls(): iterable
    {
        yield 'permissions' => ['GET', '/security/permissions'];
        yield 'roles' => ['GET', '/security/roles'];
        yield 'new role' => ['POST', '/security/roles'];
        yield 'role' => ['GET', '/security/roles/' . self::UNKNOWN_ID];
        yield 'edit role' => ['PATCH', '/security/roles/' . self::UNKNOWN_ID];
        yield 'delete role' => ['DELETE', '/security/roles/' . self::UNKNOWN_ID];
        yield 'config role' => ['PATCH', '/security/roles/ROLE_ADMIN'];
        yield 'users' => ['GET', '/security/users'];
        yield 'invite' => ['POST', '/security/users'];
        yield 'user' => ['GET', '/security/users/' . self::UNKNOWN_ID];
        yield 'edit user' => ['PATCH', '/security/users/' . self::UNKNOWN_ID];
        yield 'activity log' => ['GET', '/audit_log'];
    }

    #[DataProvider('calls')]
    public function testOnlyWhoManagesSecurityGetsIn(string $method, string $url): void
    {
        $this->call($method, $url, []);
        self::assertResponseStatusCodeSame(401);

        $this->call($method, $url, [], $this->logIn($this->user(['ROLE_ADMIN', 'ROLE_API'])));
        self::assertResponseStatusCodeSame(403);
    }

    public function testManagingSecurityNeedsTheApiRoleToo(): void
    {
        $this->call('PATCH', '/security/roles/ROLE_EDITOR', ['permissions' => ['core.security.manage']], $this->superAdmin());
        self::assertResponseIsSuccessful();

        $this->call('GET', '/security/users', token: $this->logIn($this->user(['ROLE_EDITOR'])));
        self::assertResponseStatusCodeSame(403);
        $this->call('GET', '/security/users', token: $this->logIn($this->user(['ROLE_EDITOR', 'ROLE_API'])));
        self::assertResponseIsSuccessful();
    }

    public function testRoleLifeCycle(): void
    {
        $token = $this->superAdmin();

        $role = $this->call('POST', '/security/roles', ['code' => 'ROLE_SHOP', 'label' => 'Shop', 'parents' => ['ROLE_EDITOR'], 'permissions' => ['product.index']], $token);
        self::assertResponseStatusCodeSame(201);
        self::assertSame([['ROLE_EDITOR'], ['product.index']], [$role['parents'] ?? null, $role['permissions'] ?? null]);
        self::assertIsString($role['id'] ?? null);

        $url = '/security/roles/' . $role['id'];
        $edited = $this->call('PATCH', $url, ['label' => 'Shop team'], $token);
        self::assertResponseIsSuccessful();
        // What is not sent is kept
        self::assertSame(['Shop team', ['ROLE_EDITOR'], ['product.index']], [$edited['label'] ?? null, $edited['parents'] ?? null, $edited['permissions'] ?? null]);
        $this->call('PATCH', $url, ['code' => 'ROLE_OTHER'], $token);
        self::assertResponseStatusCodeSame(422);

        $member = $this->user(['ROLE_SHOP']);
        $this->call('DELETE', $url, token: $token);
        self::assertResponseStatusCodeSame(204);
        self::assertSame(['ROLE_USER'], $this->call('GET', '/security/users/' . $member->getId(), token: $token)['roles'] ?? null);
    }

    /**
     * @return iterable<string, array{array<string, mixed>}>
     */
    public static function invalidRoles(): iterable
    {
        yield 'reserved code' => [['code' => 'ROLE_SUPER_ADMIN', 'label' => 'x']];
        yield 'malformed code' => [['code' => 'admin', 'label' => 'x']];
        yield 'unknown permission' => [['code' => 'ROLE_X', 'label' => 'x', 'permissions' => ['product.fly']]];
        yield 'unknown parent' => [['code' => 'ROLE_X', 'label' => 'x', 'parents' => ['ROLE_NOWHERE']]];
        yield 'includes the super admin' => [['code' => 'ROLE_X', 'label' => 'x', 'parents' => ['ROLE_SUPER_ADMIN']]];
        yield 'unknown field' => [['code' => 'ROLE_X', 'label' => 'x', 'id' => 'y']];
    }

    /**
     * @param array<string, mixed> $body
     */
    #[DataProvider('invalidRoles')]
    public function testInvalidRoleIsRefused(array $body): void
    {
        $this->call('POST', '/security/roles', $body, $this->superAdmin());

        self::assertResponseStatusCodeSame(422);
        self::assertSame(0, $this->entityManager()->getRepository(Role::class)->count([]));
    }

    public function testPermissionsOfAConfigRole(): void
    {
        $token = $this->superAdmin();

        $role = $this->call('PATCH', '/security/roles/ROLE_EDITOR', ['permissions' => ['product.index']], $token);

        self::assertResponseIsSuccessful();
        self::assertSame(['product.index'], $role['permissions'] ?? null);
        $this->call('PATCH', '/security/roles/ROLE_SUPER_ADMIN', ['permissions' => []], $token);
        self::assertResponseStatusCodeSame(404);
    }

    public function testAManagerCannotMakeASuperAdmin(): void
    {
        $this->call('PATCH', '/security/roles/ROLE_EDITOR', ['permissions' => ['core.security.manage']], $this->superAdmin());
        self::assertResponseIsSuccessful();
        $manager = $this->user(['ROLE_EDITOR', 'ROLE_API']);
        $token = $this->logIn($manager);

        $this->call('PATCH', '/security/users/' . $manager->getId(), ['roles' => ['ROLE_SUPER_ADMIN', 'ROLE_API']], $token);
        self::assertResponseStatusCodeSame(422);
        $this->call('POST', '/security/users', ['email' => 'new-admin@example.com', 'roles' => ['ROLE_SUPER_ADMIN']], $token);
        self::assertResponseStatusCodeSame(422);
        self::assertNull(self::getMailerMessage());
        // Nor hand the management over
        $role = $this->call('PATCH', '/security/roles/ROLE_ADMIN', ['permissions' => ['core.security.manage']], $token);
        self::assertSame([], $role['permissions'] ?? null);
    }

    public function testTheLastManagerIsKept(): void
    {
        $user = $this->user(['ROLE_SUPER_ADMIN', 'ROLE_API']);
        $token = $this->logIn($user);

        $this->call('PATCH', '/security/users/' . $user->getId(), ['enabled' => false], $token);

        self::assertResponseStatusCodeSame(422);
        self::assertTrue($this->call('GET', '/security/users/' . $user->getId(), token: $token)['enabled'] ?? null);
    }

    public function testUsersAreListedInvitedAndChanged(): void
    {
        $token = $this->superAdmin();
        $email = bin2hex(random_bytes(6)) . '@example.com';

        $created = $this->call('POST', '/security/users', ['email' => $email, 'roles' => ['ROLE_EDITOR']], $token);
        self::assertResponseStatusCodeSame(201);
        self::assertNotNull(self::getMailerMessage());
        self::assertIsString($created['id'] ?? null);

        $list = $this->call('GET', '/security/users?q=' . $email, token: $token);
        self::assertSame(1, $list['total'] ?? null);
        self::assertStringContainsString('ROLE_EDITOR', json_encode($list, \JSON_THROW_ON_ERROR));
        self::assertStringNotContainsString('password', json_encode($list, \JSON_THROW_ON_ERROR));

        $edited = $this->call('PATCH', '/security/users/' . $created['id'], ['enabled' => false], $token);
        self::assertSame([['ROLE_EDITOR', 'ROLE_USER'], false], [$edited['roles'] ?? null, $edited['enabled'] ?? null]);
        $this->call('PATCH', '/security/users/' . $created['id'], ['email' => 'other@example.com'], $token);
        self::assertResponseStatusCodeSame(422);

        $log = $this->call('GET', '/audit_log', token: $token);
        self::assertResponseIsSuccessful();
        self::assertStringContainsString($email, json_encode($log, \JSON_THROW_ON_ERROR));
        $this->call('POST', '/audit_log', [], $token);
        self::assertResponseStatusCodeSame(405);
    }

    public function testBulkActionsNeedTheRightAndTheAllowedFields(): void
    {
        $ids = [$this->product('Lamp'), $this->product('Desk')];
        $admin = $this->logIn($this->user(['ROLE_ADMIN', 'ROLE_API']));

        // Deleting a product is for a super admin
        $this->call('POST', '/product/bulk', ['action' => 'delete', 'ids' => $ids], $admin);
        self::assertResponseStatusCodeSame(403);
        $this->call('POST', '/product/bulk', ['action' => 'edit', 'ids' => $ids, 'values' => ['price' => 1]], $admin);
        self::assertResponseStatusCodeSame(422);
        $this->call('POST', '/product/bulk', ['action' => 'fly', 'ids' => $ids], $admin);
        self::assertResponseStatusCodeSame(400);
        $this->call('POST', '/product/bulk', ['action' => 'edit', 'ids' => ["' OR 1=1"], 'values' => ['active' => false]], $admin);
        self::assertResponseStatusCodeSame(400);
        $this->call('POST', '/product/bulk', ['action' => 'edit', 'ids' => $ids, 'values' => ['category' => self::UNKNOWN_ID]], $admin);
        self::assertResponseStatusCodeSame(422);

        self::assertSame(['count' => 2], $this->call('POST', '/product/bulk', ['action' => 'edit', 'ids' => $ids, 'values' => ['active' => false]], $admin));
        self::assertSame(['count' => 2], $this->call('POST', '/product/bulk', ['action' => 'feature', 'ids' => $ids], $admin));
        $this->entityManager()->clear();
        self::assertSame(2, $this->entityManager()->getRepository(Product::class)->count(['active' => false, 'featured' => true]));

        self::assertSame(['count' => 2], $this->call('POST', '/product/bulk', ['action' => 'delete', 'ids' => $ids], $this->superAdmin()));
        self::assertSame(0, $this->entityManager()->getRepository(Product::class)->count([]));
    }

    public function testOpenApiDescribesTheAdministrationToManagersOnly(): void
    {
        $admin = $this->call('GET', '/openapi.json', token: $this->logIn($this->user(['ROLE_ADMIN', 'ROLE_API'])));
        self::assertIsArray($admin['paths'] ?? null);
        self::assertArrayHasKey('/api/login', $admin['paths']);
        self::assertArrayNotHasKey('/api/security/users', $admin['paths']);
        self::assertArrayNotHasKey('/api/audit_log', $admin['paths']);

        $super = $this->call('GET', '/openapi.json', token: $this->superAdmin());
        self::assertIsArray($super['paths'] ?? null);
        self::assertArrayHasKey('/api/security/users', $super['paths']);
        self::assertArrayHasKey('/api/audit_log', $super['paths']);
    }

    private function superAdmin(): string
    {
        return $this->logIn($this->user(['ROLE_SUPER_ADMIN', 'ROLE_API']));
    }

    private function product(string $name): string
    {
        $product = new Product()->setName($name)->setPrice(10);
        $this->entityManager()->persist($product);
        $this->entityManager()->flush();

        return (string) $product->getId();
    }
}

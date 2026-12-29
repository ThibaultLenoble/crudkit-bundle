<?php

declare(strict_types=1);

namespace CrudKit\Bundle\Tests\Functional\Access;

use CrudKit\Bundle\Access\SecurityChangeException;
use CrudKit\Bundle\Access\SecurityManager;
use CrudKit\Bundle\Access\SecurityModel;
use CrudKit\Bundle\Entity\Access\Permission;
use CrudKit\Bundle\Entity\Access\Role;
use CrudKit\Bundle\Entity\User\AbstractUser;
use CrudKit\Bundle\Tests\App\Entity\Product;
use CrudKit\Bundle\Tests\App\Entity\User;
use CrudKit\Bundle\Tests\Functional\TestHelpers;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken;
use Symfony\Contracts\Cache\CacheInterface;

final class SecurityAdminTest extends WebTestCase
{
    use TestHelpers;

    private const array PAGES = ['/admin/security/roles', '/admin/security/roles/new', '/admin/security/roles/config/ROLE_ADMIN', '/admin/security/users'];

    private KernelBrowser $client;

    protected function setUp(): void
    {
        $this->client = self::createClient();
        $this->clearCache();
    }

    protected function tearDown(): void
    {
        // Rolled-back test data must not survive in the shared cache
        $this->clearCache();
        parent::tearDown();
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function pages(): iterable
    {
        foreach (self::PAGES as $page) {
            yield $page => [$page];
        }
    }

    #[DataProvider('pages')]
    public function testAdminWithoutTheManagePermissionIsRefused(string $page): void
    {
        $this->logIn(['ROLE_ADMIN']);

        $this->client->request('GET', $page);

        self::assertResponseStatusCodeSame(403);
    }

    #[DataProvider('pages')]
    public function testSuperAdminOpensEveryPage(string $page): void
    {
        $this->logIn(['ROLE_SUPER_ADMIN']);

        $this->client->request('GET', $page);

        self::assertResponseIsSuccessful();
        self::assertStringContainsString('no-store', (string) $this->client->getResponse()->headers->get('Cache-Control'));
    }

    public function testRoleGivenTheManagePermissionOpensThePages(): void
    {
        // Includes ROLE_ADMIN from the back-office: passes the access_control of /admin
        $this->role('ROLE_SECURITY', ['ROLE_ADMIN']);
        $this->grant(SecurityModel::MANAGE, ['ROLE_SECURITY']);
        $this->logIn(['ROLE_SECURITY']);

        foreach (self::PAGES as $page) {
            $this->client->request('GET', $page);
            self::assertResponseIsSuccessful($page);
        }
    }

    public function testRoleIsCreatedEditedAndDeleted(): void
    {
        $this->logIn(['ROLE_SUPER_ADMIN']);

        $this->submitRole('/admin/security/roles/new', ['code' => 'role_writer', 'label' => 'Writer', 'parents' => ['ROLE_EDITOR']]);
        self::assertResponseRedirects('/admin/security/roles', 303);
        $role = $this->findRole('ROLE_WRITER');
        self::assertSame(['ROLE_EDITOR'], $role->getParents());

        $this->submitRole('/admin/security/roles/' . $role->getId(), ['label' => 'Author', 'parents' => ['ROLE_EDITOR']]);
        self::assertSame('Author', $this->findRole('ROLE_WRITER')->getLabel());

        $crawler = $this->client->request('GET', '/admin/security/roles');
        $this->client->submit($crawler->filter('tr[data-role="ROLE_WRITER"] form')->form());
        self::assertResponseRedirects('/admin/security/roles', 303);
        self::assertNull($this->entityManager()->getRepository(Role::class)->findOneBy(['code' => 'ROLE_WRITER']));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function badCodes(): iterable
    {
        yield 'super admin' => ['ROLE_SUPER_ADMIN'];
        yield 'built in' => ['ROLE_USER'];
        yield 'no prefix' => ['EDITOR'];
        yield 'markup' => ['ROLE_<b>'];
    }

    #[DataProvider('badCodes')]
    public function testReservedOrInvalidCodeIsRefused(string $code): void
    {
        $this->logIn(['ROLE_SUPER_ADMIN']);

        $this->client->request('GET', '/admin/security/roles/new');
        $this->client->submitForm('Save', ['role[code]' => $code, 'role[label]' => 'Nope']);

        self::assertResponseStatusCodeSame(422);
        self::assertSame(0, $this->entityManager()->getRepository(Role::class)->count([]));
    }

    public function testRoleCannotIncludeItselfThroughOthers(): void
    {
        $this->role('ROLE_A', []);
        $this->role('ROLE_B', ['ROLE_A']);
        $this->logIn(['ROLE_SUPER_ADMIN']);

        $this->submitRole('/admin/security/roles/' . $this->findRole('ROLE_A')->getId(), ['label' => 'A', 'parents' => ['ROLE_B']]);

        self::assertResponseStatusCodeSame(422);
        self::assertSame([], $this->findRole('ROLE_A')->getParents());
    }

    public function testRoleDeletionNeedsTheCsrfToken(): void
    {
        $id = (string) $this->role('ROLE_KEPT', [])->getId();
        $this->logIn(['ROLE_SUPER_ADMIN']);

        $this->client->request('POST', '/admin/security/roles/' . $id . '/delete', ['_token' => 'forged']);

        self::assertResponseStatusCodeSame(403);
        $this->findRole('ROLE_KEPT');
    }

    public function testRolePermissionsReplaceTheRoleOfTheCode(): void
    {
        $this->logIn(['ROLE_SUPER_ADMIN']);
        $permissions = array_values(array_diff($this->manager()->permissionsOf('ROLE_ADMIN'), ['product.index']));
        $permissions[] = 'product.delete';

        $this->submitPermissions('ROLE_ADMIN', $permissions);
        self::assertResponseRedirects('/admin/security/roles', 303);

        $this->logIn(['ROLE_ADMIN']);
        $this->client->request('GET', '/admin/product');
        self::assertResponseStatusCodeSame(403);
        $product = new Product()->setName('Lamp');
        $this->entityManager()->persist($product);
        $this->entityManager()->flush();
        $crawler = $this->client->request('GET', '/admin/product/' . $product->getId());
        self::assertResponseIsSuccessful();
        self::assertCount(1, $crawler->filter('form[action$="/delete"]'));

        // ROLE_SUPER_ADMIN keeps everything, even what nobody is granted
        $this->logIn(['ROLE_SUPER_ADMIN']);
        $this->client->request('GET', '/admin/product');
        self::assertResponseIsSuccessful();
    }

    public function testOtherRolesKeepTheirPermissions(): void
    {
        $this->role('ROLE_WRITER', []);
        $this->grant('category.index', ['ROLE_EDITOR']);
        $this->logIn(['ROLE_SUPER_ADMIN']);

        $this->submitRole('/admin/security/roles/' . $this->findRole('ROLE_WRITER')->getId(), [
            'label' => 'Writer',
            'permissions' => ['category.index', 'product.show'],
        ]);
        self::assertResponseRedirects('/admin/security/roles', 303);

        self::assertSame(['category.index', 'product.show'], $this->manager()->permissionsOf('ROLE_WRITER'));
        self::assertSame(['ROLE_EDITOR', 'ROLE_WRITER'], $this->manager()->matrix()['category.index'] ?? null);
    }

    public function testRoleScreenTicksTheGrantedPermissions(): void
    {
        $this->role('ROLE_WRITER', []);
        $this->grant('product.show', ['ROLE_WRITER']);
        $this->logIn(['ROLE_SUPER_ADMIN']);

        $crawler = $this->client->request('GET', '/admin/security/roles/' . $this->findRole('ROLE_WRITER')->getId());

        self::assertSame('checked', $crawler->filter('input[value="product.show"]')->attr('checked'));
        self::assertNull($crawler->filter('input[value="product.index"]')->attr('checked'));
        // One card per resource, a toggle per action
        self::assertCount(1, $crawler->filter('.c-permissions__group .c-switch[data-permission="product.show"] input[type="checkbox"]'));
        // Declared by #[AsPermission] in the application
        self::assertCount(1, $crawler->filter('input[value="report.export"]'));
    }

    public function testConfigRoleScreenTicksItsPermissions(): void
    {
        $this->logIn(['ROLE_SUPER_ADMIN']);

        $crawler = $this->client->request('GET', '/admin/security/roles/config/ROLE_ADMIN');

        // Saving the screen untouched must keep every permission of the role
        self::assertNotSame([], $this->manager()->permissionsOf('ROLE_ADMIN'));
        foreach ($this->manager()->permissionsOf('ROLE_ADMIN') as $permission) {
            self::assertSame('checked', $crawler->filter('input[value="' . $permission . '"]')->attr('checked'), $permission);
        }
        self::assertNull($crawler->filter('input[value="product.delete"]')->attr('checked'));
    }

    public function testUnknownPermissionIsRefused(): void
    {
        $this->logIn(['ROLE_SUPER_ADMIN']);

        $this->submitPermissions('ROLE_ADMIN', ['foo.bar']);

        self::assertResponseStatusCodeSame(422);
        self::assertSame(0, $this->entityManager()->getRepository(Permission::class)->count([]));
    }

    public function testUnknownOrDatabaseRoleHasNoConfigScreen(): void
    {
        $this->role('ROLE_WRITER', []);
        $this->logIn(['ROLE_SUPER_ADMIN']);

        $this->client->request('GET', '/admin/security/roles/config/ROLE_HACKER');
        self::assertResponseStatusCodeSame(404);
        $this->client->request('GET', '/admin/security/roles/config/ROLE_WRITER');
        self::assertResponseStatusCodeSame(404);
        $this->client->request('GET', '/admin/security/roles/config/ROLE_SUPER_ADMIN');
        self::assertResponseStatusCodeSame(404);
    }

    public function testRolePermissionsNeedTheCsrfToken(): void
    {
        $this->logIn(['ROLE_SUPER_ADMIN']);

        $this->client->request('POST', '/admin/security/roles/config/ROLE_ADMIN', ['form' => ['permissions' => ['product.index'], '_token' => 'forged']]);

        self::assertResponseStatusCodeSame(422);
        self::assertSame(0, $this->entityManager()->getRepository(Permission::class)->count([]));
    }

    public function testOnlyASuperAdminChangesWhoManagesSecurity(): void
    {
        $this->role('ROLE_SECURITY', ['ROLE_ADMIN']);
        $this->grant(SecurityModel::MANAGE, ['ROLE_SECURITY']);
        $this->logIn(['ROLE_SECURITY']);

        // The box is disabled, and a forged value is ignored
        $crawler = $this->client->request('GET', '/admin/security/roles/config/ROLE_ADMIN');
        self::assertSame('disabled', $crawler->filter('input[value="core.security.manage"]')->attr('disabled'));
        $this->submitPermissions('ROLE_ADMIN', [...$this->manager()->permissionsOf('ROLE_ADMIN'), SecurityModel::MANAGE]);

        $this->logIn(['ROLE_ADMIN']);
        $this->client->request('GET', '/admin/security/roles');
        self::assertResponseStatusCodeSame(403);
    }

    public function testDeclaredPermissionIsDeniedUntilGiven(): void
    {
        $this->logIn(['ROLE_ADMIN']);
        $this->client->request('GET', '/admin/reports/export');
        self::assertResponseStatusCodeSame(403);

        $this->logIn(['ROLE_SUPER_ADMIN']);
        $this->submitPermissions('ROLE_ADMIN', [...$this->manager()->permissionsOf('ROLE_ADMIN'), 'report.export']);
        self::assertResponseRedirects('/admin/security/roles', 303);

        $this->logIn(['ROLE_ADMIN']);
        $this->client->request('GET', '/admin/reports/export');
        self::assertResponseIsSuccessful();
    }

    public function testOnlyASuperAdminGrantsOrRemovesSuperAdmin(): void
    {
        $this->role('ROLE_SECURITY', ['ROLE_ADMIN']);
        $this->grant(SecurityModel::MANAGE, ['ROLE_SECURITY']);
        $other = $this->account(['ROLE_ADMIN']);
        $super = $this->account(['ROLE_SUPER_ADMIN']);
        $actor = $this->token($this->account(['ROLE_SECURITY']));

        foreach ([[$other, ['ROLE_ADMIN', 'ROLE_SUPER_ADMIN']], [$super, ['ROLE_ADMIN']]] as [$user, $roles]) {
            try {
                $this->manager()->saveUser($user, $roles, true, $actor);
                self::fail('A manager changed the super admin role.');
            } catch (SecurityChangeException $exception) {
                self::assertSame('core.security.super_admin_only', $exception->getMessage());
            }
        }

        // Through the screen, the choice is not even offered (neither a box nor an option)
        $this->logIn(['ROLE_SECURITY']);
        $crawler = $this->client->request('GET', '/admin/security/users/' . $other->getId());
        self::assertCount(1, $crawler->filter('select[name="user_access[roles][]"]'));
        self::assertCount(0, $crawler->filter('[value="ROLE_SUPER_ADMIN"]'));
    }

    public function testRolesOfAUserAreChosenAsTags(): void
    {
        $other = $this->account(['ROLE_ADMIN']);
        $this->logIn(['ROLE_SUPER_ADMIN']);

        $crawler = $this->client->request('GET', '/admin/security/users/' . $other->getId());

        $select = $crawler->filter('select[name="user_access[roles][]"]');
        self::assertNotNull($select->attr('multiple'));
        self::assertSame('', $select->attr('data-core-tags'));
        // A super admin is offered the super admin role; the roles held are chosen
        self::assertCount(1, $select->filter('option[value="ROLE_SUPER_ADMIN"]'));
        self::assertSame(['ROLE_ADMIN'], $select->filter('option[selected]')->each(static fn ($option): string => (string) $option->attr('value')));
    }

    public function testLastManagerCannotLockEveryoneOut(): void
    {
        $super = $this->account(['ROLE_SUPER_ADMIN']);
        $actor = $this->token($super);

        foreach ([[['ROLE_ADMIN'], true], [['ROLE_SUPER_ADMIN'], false]] as [$roles, $enabled]) {
            try {
                $this->manager()->saveUser($super, $roles, $enabled, $actor);
                self::fail('The last manager locked everyone out.');
            } catch (SecurityChangeException $exception) {
                self::assertSame('core.security.last_manager', $exception->getMessage());
            }
            $this->entityManager()->refresh($super);
        }

        self::assertContains('ROLE_SUPER_ADMIN', $super->getRoles());
        self::assertTrue($super->isEnabled());
    }

    public function testDeletingTheOnlyManagingRoleIsRefused(): void
    {
        $role = $this->role('ROLE_SECURITY', ['ROLE_ADMIN']);
        $this->grant(SecurityModel::MANAGE, ['ROLE_SECURITY']);
        $this->account(['ROLE_SECURITY']);

        try {
            $this->manager()->deleteRole($role, $this->token(new User()->setRoles(['ROLE_SUPER_ADMIN'])));
            self::fail('The only managing role was deleted.');
        } catch (SecurityChangeException $exception) {
            self::assertSame('core.security.last_manager', $exception->getMessage());
        }
        $this->findRole('ROLE_SECURITY');
    }

    public function testDeletingARoleLoadsOnlyTheUsersHoldingIt(): void
    {
        $this->account(['ROLE_SUPER_ADMIN']);
        foreach (range(1, 5) as $i) {
            $this->account(['ROLE_ADMIN']);
        }
        $holder = $this->account(['ROLE_GONE']);
        $this->role('ROLE_GONE', []);
        // Nothing in memory before the deletion
        $this->entityManager()->clear();
        $role = $this->findRole('ROLE_GONE');

        $this->manager()->deleteRole($role, $this->token(new User()->setRoles(['ROLE_SUPER_ADMIN'])));

        $loaded = $this->entityManager()->getUnitOfWork()->getIdentityMap()[User::class] ?? [];
        self::assertSame([(string) $holder->getId()], array_map(strval(...), array_keys($loaded)));
    }

    public function testDeletedRoleIsTakenFromUsersAndPermissions(): void
    {
        $this->account(['ROLE_SUPER_ADMIN']);
        $role = $this->role('ROLE_GONE', []);
        $this->grant('product.index', ['ROLE_ADMIN', 'ROLE_GONE']);
        $user = $this->account(['ROLE_GONE', 'ROLE_ADMIN']);

        $this->manager()->deleteRole($role, $this->token(new User()->setRoles(['ROLE_SUPER_ADMIN'])));

        $this->entityManager()->refresh($user);
        self::assertNotContains('ROLE_GONE', $user->getRoles());
        self::assertSame(['ROLE_ADMIN'], $this->manager()->matrix()['product.index'] ?? null);
    }

    public function testRoleChangeLogsTheUserOut(): void
    {
        $actor = $this->token($this->account(['ROLE_SUPER_ADMIN']));
        $user = $this->account(['ROLE_ADMIN']);
        $this->client->loginUser($user);
        $this->client->request('GET', '/admin/');
        self::assertResponseIsSuccessful();

        $this->manager()->saveUser($user, ['ROLE_ADMIN', 'ROLE_EDITOR'], true, $actor);

        $this->client->request('GET', '/admin/');
        self::assertResponseRedirects('http://localhost/admin/login');
    }

    public function testUsersAreListedAndSearched(): void
    {
        $this->account(['ROLE_ADMIN'], 'findme@example.com');
        $this->logIn(['ROLE_SUPER_ADMIN']);

        $crawler = $this->client->request('GET', '/admin/security/users?q=findme');

        self::assertResponseIsSuccessful();
        self::assertCount(1, $crawler->filter('tbody tr'));
        self::assertStringContainsString('findme@example.com', $crawler->filter('tbody')->text());
    }

    /**
     * Posts the role form with the token of the page (BrowserKit cannot tick a checkbox group by value).
     *
     * @param array<string, mixed> $data
     */
    private function submitRole(string $url, array $data): void
    {
        $crawler = $this->client->request('GET', $url);
        $token = (string) $crawler->filter('input[name="role[_token]"]')->attr('value');

        $this->client->request('POST', $url, ['role' => [...$data, '_token' => $token]]);
    }

    /**
     * @param list<string> $permissions
     */
    private function submitPermissions(string $code, array $permissions): void
    {
        $url = '/admin/security/roles/config/' . $code;
        $crawler = $this->client->request('GET', $url);
        $token = (string) $crawler->filter('input[name="form[_token]"]')->attr('value');

        $this->client->request('POST', $url, ['form' => ['permissions' => $permissions, '_token' => $token]]);
    }

    /**
     * @param list<string> $roles
     */
    private function logIn(array $roles): void
    {
        $this->client->getCookieJar()->clear();
        $this->client->loginUser($this->account($roles));
    }

    /**
     * @param list<string> $parents
     */
    private function role(string $code, array $parents): Role
    {
        $role = new Role()->setCode($code)->setLabel($code);
        $role->setParents($parents);
        $this->entityManager()->persist($role);
        $this->entityManager()->flush();

        return $role;
    }

    /**
     * @param list<string> $roles
     */
    private function grant(string $permission, array $roles): void
    {
        $this->entityManager()->persist(new Permission($permission)->setRoles($roles));
        $this->entityManager()->flush();
    }

    private function findRole(string $code): Role
    {
        $this->entityManager()->clear();
        $role = $this->entityManager()->getRepository(Role::class)->findOneBy(['code' => $code]);
        self::assertInstanceOf(Role::class, $role);

        return $role;
    }

    private function token(AbstractUser $user): UsernamePasswordToken
    {
        return new UsernamePasswordToken($user, 'main', $user->getRoles());
    }

    private function manager(): SecurityManager
    {
        $manager = self::getContainer()->get(SecurityManager::class);
        self::assertInstanceOf(SecurityManager::class, $manager);

        return $manager;
    }

    private function clearCache(): void
    {
        $cache = self::getContainer()->get(SecurityModel::CACHE_POOL);
        self::assertInstanceOf(CacheInterface::class, $cache);
        $cache->delete('model');
    }
}

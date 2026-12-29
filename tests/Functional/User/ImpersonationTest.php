<?php

declare(strict_types=1);

namespace CrudKit\Bundle\Tests\Functional\User;

use CrudKit\Bundle\Access\SecurityModel;
use CrudKit\Bundle\Entity\Access\Permission;
use CrudKit\Bundle\Entity\Audit\AuditEntry;
use CrudKit\Bundle\Tests\App\Entity\Product;
use CrudKit\Bundle\Tests\App\Entity\User;
use CrudKit\Bundle\Tests\Functional\TestHelpers;
use CrudKit\Bundle\User\ImpersonationManager;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken;

final class ImpersonationTest extends WebTestCase
{
    use TestHelpers;

    private KernelBrowser $client;

    protected function setUp(): void
    {
        $this->client = self::createClient(['environment' => 'test_impersonation']);
        $this->client->disableReboot();
        $this->model()->invalidate();
    }

    public function testSuperAdminUsesAnAccountAndComesBack(): void
    {
        $admin = $this->account(['ROLE_SUPER_ADMIN']);
        $target = $this->account(['ROLE_ADMIN']);
        $this->client->loginUser($admin);

        $this->start($target);
        self::assertResponseRedirects('/admin/', 303);
        $this->client->followRedirect();
        self::assertSelectorTextContains('[data-impersonation]', $target->getEmail());
        // With their rights, not those of the super admin
        $this->client->request('GET', '/admin/security/users');
        self::assertResponseStatusCodeSame(403);

        $this->client->request('GET', '/admin/');
        $this->client->submit($this->client->getCrawler()->filter('[data-impersonation] form')->form());
        self::assertResponseRedirects('/admin/', 303);
        $this->client->followRedirect();
        self::assertSelectorNotExists('[data-impersonation]');
        $this->client->request('GET', '/admin/security/users');
        self::assertResponseIsSuccessful();

        self::assertSame(
            [['impersonate', $admin->getEmail(), $target->getEmail()], ['impersonate_end', $admin->getEmail(), $target->getEmail()]],
            array_map(static fn (AuditEntry $entry): array => [$entry->getAction()->value, $entry->getActor(), $entry->getEntityLabel()], $this->entries(['impersonate', 'impersonate_end'])),
        );
    }

    public function testWhatIsDoneIsLoggedUnderBothNames(): void
    {
        $admin = $this->account(['ROLE_SUPER_ADMIN']);
        $target = $this->account(['ROLE_ADMIN']);
        $this->client->loginUser($admin);
        $this->start($target);

        $this->client->request('GET', '/admin/product/new');
        $form = $this->client->getCrawler()->filter('main form[name=product]')->form(['product[name]' => 'Lamp', 'product[price]' => '10']);
        $this->client->submit($form);
        self::assertSame(1, $this->entityManager()->getRepository(Product::class)->count(['name' => 'Lamp']));

        $entry = $this->entityManager()->getRepository(AuditEntry::class)->findOneBy(['entityType' => 'product']);
        self::assertInstanceOf(AuditEntry::class, $entry);
        self::assertSame([$admin->getEmail(), $target->getEmail()], [$entry->getActor(), $entry->getActingAs()]);
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function accountPages(): iterable
    {
        yield 'account' => ['GET', '/admin/account'];
        yield 'password and language' => ['POST', '/admin/account'];
        yield 'sessions' => ['POST', '/admin/account/sessions/close-others'];
        yield 'two-factor' => ['GET', '/admin/account/two-factor'];
        yield 'two-factor off' => ['POST', '/admin/account/two-factor/disable'];
    }

    #[DataProvider('accountPages')]
    public function testSecurityOfTheAccountIsOutOfReach(string $method, string $path): void
    {
        $this->client->loginUser($this->account(['ROLE_SUPER_ADMIN']));
        $this->start($this->account(['ROLE_ADMIN']));

        $this->client->request($method, $path);

        self::assertResponseStatusCodeSame(403);
    }

    public function testAccountWithoutTheBackOfficeStillHasTheWayBack(): void
    {
        $this->client->loginUser($this->account(['ROLE_SUPER_ADMIN']));
        $this->start($this->account([]));

        $crawler = $this->client->followRedirect();
        self::assertResponseStatusCodeSame(403);
        $this->client->submit($crawler->filter('[data-impersonation] form')->form());
        $this->client->followRedirect();

        self::assertResponseIsSuccessful();
        self::assertSelectorNotExists('[data-impersonation]');
    }

    /**
     * @return iterable<string, array{list<string>, bool}>
     */
    public static function protectedAccounts(): iterable
    {
        yield 'super admin' => [['ROLE_SUPER_ADMIN'], true];
        yield 'disabled account' => [['ROLE_ADMIN'], false];
    }

    /**
     * @param list<string> $roles
     */
    #[DataProvider('protectedAccounts')]
    public function testProtectedAccountsAreRefused(array $roles, bool $enabled): void
    {
        $admin = $this->account(['ROLE_SUPER_ADMIN']);
        $target = $this->account($roles);
        $target->setEnabled($enabled);
        $this->entityManager()->flush();
        $this->client->loginUser($admin);

        $this->client->request('GET', '/admin/security/users/' . $target->getId());
        self::assertResponseIsSuccessful();
        self::assertSelectorNotExists('[data-impersonate]');
        self::assertFalse($this->allowed($admin, $target));
        self::assertFalse($this->allowed($admin, $admin));
    }

    public function testStartNeedsThePermissionAndTheCsrfToken(): void
    {
        $target = $this->account(['ROLE_EDITOR']);
        $this->client->loginUser($this->account(['ROLE_ADMIN']));
        $this->client->request('POST', '/admin/impersonation/' . $target->getId());
        self::assertResponseStatusCodeSame(403);

        $this->client->loginUser($this->account(['ROLE_SUPER_ADMIN']));
        $this->client->request('POST', '/admin/impersonation/' . $target->getId(), ['_token' => 'forged']);
        self::assertResponseStatusCodeSame(403);
        $this->client->request('GET', '/admin/impersonation/' . $target->getId());
        self::assertResponseStatusCodeSame(405);
        self::assertSame([], $this->entries(['impersonate']));
    }

    public function testAnImpersonatorNeverGainsARole(): void
    {
        $this->grant(['ROLE_EDITOR']);
        $support = $this->account(['ROLE_EDITOR']);

        self::assertTrue($this->allowed($support, $this->account([])));
        self::assertTrue($this->allowed($support, $this->account(['ROLE_EDITOR'])));
        self::assertFalse($this->allowed($support, $this->account(['ROLE_ADMIN'])));
    }

    public function testImpersonationEndsWithThePermission(): void
    {
        $this->grant(['ROLE_ADMIN']);
        $support = $this->account(['ROLE_ADMIN', 'ROLE_SUPER_ADMIN']);
        $target = $this->account(['ROLE_ADMIN']);
        $this->client->loginUser($support);
        $this->start($target);
        $this->client->request('GET', '/admin/');
        self::assertResponseIsSuccessful();

        $user = $this->entityManager()->find(User::class, $target->getId());
        self::assertInstanceOf(User::class, $user);
        // The user becomes someone who may not be impersonated
        $user->setRoles(['ROLE_SUPER_ADMIN']);
        $this->entityManager()->flush();

        $this->client->request('GET', '/admin/');
        self::assertResponseRedirects('http://localhost/admin/login');
    }

    public function testNothingExistsUnlessEnabled(): void
    {
        self::ensureKernelShutdown();
        $this->client = self::createClient();
        $target = $this->account(['ROLE_ADMIN']);
        $this->client->loginUser($this->account(['ROLE_SUPER_ADMIN']));

        $this->client->request('POST', '/admin/impersonation/' . $target->getId());
        self::assertResponseStatusCodeSame(404);
        $this->client->request('GET', '/admin/security/users/' . $target->getId());
        self::assertResponseIsSuccessful();
        self::assertSelectorNotExists('[data-impersonate]');
    }

    private function start(User $target): void
    {
        $crawler = $this->client->request('GET', '/admin/security/users/' . $target->getId());
        self::assertResponseIsSuccessful();
        $this->client->submit($crawler->filter('form[data-impersonate]')->form());
    }

    private function allowed(User $actor, User $target): bool
    {
        $manager = self::getContainer()->get(ImpersonationManager::class);
        self::assertInstanceOf(ImpersonationManager::class, $manager);

        return $manager->isAllowed(new UsernamePasswordToken($actor, 'main', $actor->getRoles()), $target);
    }

    /**
     * @param list<string> $roles
     */
    private function grant(array $roles): void
    {
        $this->entityManager()->persist(new Permission(ImpersonationManager::PERMISSION, $roles));
        $this->entityManager()->flush();
        $this->model()->invalidate();
    }

    private function model(): SecurityModel
    {
        $model = self::getContainer()->get(SecurityModel::class);
        self::assertInstanceOf(SecurityModel::class, $model);

        return $model;
    }

    /**
     * @param list<string> $actions
     *
     * @return list<AuditEntry>
     */
    private function entries(array $actions): array
    {
        return array_values($this->entityManager()->getRepository(AuditEntry::class)->findBy(['action' => $actions], ['id' => 'ASC']));
    }
}

<?php

declare(strict_types=1);

namespace CrudKit\Bundle\Tests\Functional\Security;

use CrudKit\Bundle\Access\SecurityChangeException;
use CrudKit\Bundle\Access\SecurityManager;
use CrudKit\Bundle\Access\SecurityModel;
use CrudKit\Bundle\Api\ApiTokenManager;
use CrudKit\Bundle\Entity\Access\Permission;
use CrudKit\Bundle\Entity\Access\Role;
use CrudKit\Bundle\Entity\Api\ApiToken;
use CrudKit\Bundle\Entity\Audit\AuditEntry;
use CrudKit\Bundle\Entity\User\AbstractUser;
use CrudKit\Bundle\Tests\Functional\TestHelpers;
use CrudKit\Bundle\User\ImpersonationManager;
use CrudKit\Bundle\User\TwoFactorManager;
use CrudKit\Bundle\User\UserManager;
use OTPHP\TOTP;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\Clock\NativeClock;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\TerminableInterface;
use Symfony\Component\Mime\Email;
use Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken;

/**
 * Attacks tried during the security audit (docs/security-audit.md), each one refused.
 */
final class HardeningTest extends WebTestCase
{
    use TestHelpers;

    private const string PASSWORD = 'correct horse battery staple 42';

    private KernelBrowser $client;

    protected function setUp(): void
    {
        $this->client = self::createClient();
        $this->client->disableReboot();
    }

    public function testForgedHostDoesNotReachTheResetLink(): void
    {
        $this->user('victim@example.com');
        $this->client->request('GET', '/admin/password/forgot', server: ['HTTP_HOST' => 'evil.example']);
        $this->client->submitForm('Send the link', ['forgot_password[email]' => 'victim@example.com'], serverParameters: ['HTTP_HOST' => 'evil.example']);

        $message = self::getMailerMessage();
        self::assertInstanceOf(Email::class, $message);
        self::assertStringContainsString('http://localhost/admin/password/reset/', (string) $message->getTextBody());
        self::assertStringNotContainsString('evil.example', $message->getTextBody() . $message->getHtmlBody());
    }

    public function testNobodyWaitsForTheResetEmail(): void
    {
        $this->user('slow@example.com');
        $crawler = $this->client->request('GET', '/admin/password/forgot');
        $form = $crawler->selectButton('Send the link')->form(['forgot_password[email]' => 'slow@example.com']);
        $request = Request::create($form->getUri(), 'POST', $form->getPhpValues(), $this->client->getCookieJar()->allValues($form->getUri()));
        $kernel = $this->client->getKernel();

        // The answer leaves before the e-mail: its delay would tell which addresses have an account
        $response = $kernel->handle($request);
        self::assertSame(303, $response->getStatusCode());
        self::assertEmailCount(0);
        self::assertInstanceOf(TerminableInterface::class, $kernel);
        $kernel->terminate($request, $response);
        self::assertEmailCount(1);
    }

    public function testOpenSessionAloneDoesNotTurnTwoFactorOn(): void
    {
        $user = $this->user('open@example.com');
        $this->client->loginUser($user);
        $crawler = $this->client->request('GET', '/admin/account/two-factor');
        $secret = $crawler->filter('[data-totp-secret]')->text();
        $token = $crawler->filter('form.c-form input[name=_token]')->attr('value');

        foreach ([[], ['password' => 'wrong']] as $password) {
            $this->client->request('POST', '/admin/account/two-factor', ['code' => self::code($secret), '_token' => $token, ...$password]);
            self::assertFalse($this->reload($user)->isTotpAuthenticationEnabled());
        }
        $this->client->request('POST', '/admin/account/two-factor', ['code' => self::code($secret), '_token' => $token, 'password' => self::PASSWORD]);
        self::assertTrue($this->reload($user)->isTotpAuthenticationEnabled());
    }

    public function testOpenSessionCannotGuessThePassword(): void
    {
        $user = $this->user('guess@example.com');
        $this->client->loginUser($user);
        foreach ([...array_fill(0, 5, 'wrong'), self::PASSWORD] as $current) {
            $crawler = $this->client->request('GET', '/admin/account');
            $new = ['first' => 'another long passphrase 77', 'second' => 'another long passphrase 77'];
            $this->client->submit($crawler->filter('form[name=change_password]')->form(), ['change_password' => ['current' => $current, 'password' => $new]]);
        }

        self::assertSame($user->getPassword(), $this->reload($user)->getPassword());
    }

    public function testOpenSessionCannotGuessTheCodeThatTurnsTwoFactorOff(): void
    {
        [$user, $secret] = $this->enrolled('off@example.com');
        $this->client->loginUser($user);
        foreach ([...array_fill(0, 5, '000000'), self::code($secret)] as $code) {
            $token = $this->client->request('GET', '/admin/account/two-factor')->filter('form.c-form input[name=_token]')->attr('value');
            $this->client->request('POST', '/admin/account/two-factor/disable', ['code' => $code, '_token' => $token]);
        }

        self::assertTrue($this->reload($user)->isTotpAuthenticationEnabled());
    }

    public function testChangingTwoFactorEndsTheLoginsOfTheApi(): void
    {
        [$user, $secret] = $this->enrolled('api@example.com');
        $this->service(ApiTokenManager::class)->createLogin($user, 'Phone');
        $this->client->loginUser($user);
        $this->client->request('GET', '/admin/account/two-factor');
        $this->client->submitForm('Disable', ['code' => self::code($secret)]);

        self::assertFalse($this->reload($user)->isTotpAuthenticationEnabled());
        self::assertSame(0, $this->entityManager()->getRepository(ApiToken::class)->count([]));
    }

    public function testCodeOfTheSecondStepIsAcceptedOnce(): void
    {
        [, $secret] = $this->enrolled('replay@example.com');
        $code = self::code($secret);
        $location = '';
        foreach ([1, 2] as $attempt) {
            $this->client->getCookieJar()->clear();
            $this->client->request('GET', '/admin/login');
            $this->client->submitForm('Log in', ['_username' => 'replay@example.com', '_password' => self::PASSWORD]);
            $this->client->request('GET', '/admin/2fa');
            $this->client->submitForm('Verify', ['_auth_code' => $code]);
            $this->client->request('GET', '/admin/');
            $location = (string) $this->client->getResponse()->headers->get('Location');
            self::assertSame(1 === $attempt ? '' : 'http://localhost/admin/2fa', $location);
        }
    }

    public function testPasswordTypedInTheWrongFieldIsNotLogged(): void
    {
        $this->client->request('GET', '/admin/login');
        $this->client->submitForm('Log in', ['_username' => 'my secret passphrase', '_password' => 'x']);

        foreach ($this->entityManager()->getRepository(AuditEntry::class)->findAll() as $entry) {
            self::assertStringNotContainsString('secret', (string) $entry->getActor());
        }
    }

    public function testManagerCannotAllowImpersonation(): void
    {
        $this->impersonationKernel();
        [$manager, $token] = $this->manager();

        $this->service(SecurityManager::class)->saveRolePermissions('ROLE_MANAGER', [ImpersonationManager::PERMISSION], $token);

        self::assertNotContains(ImpersonationManager::PERMISSION, $this->service(SecurityManager::class)->permissionsOf('ROLE_MANAGER'));
        self::assertFalse($this->service(ImpersonationManager::class)->isAllowed($token, $this->account([])), $manager->getEmail());
    }

    public function testManagerCannotReachTheSuperAdminThroughAnotherRole(): void
    {
        $this->impersonationKernel();
        [$manager, $token] = $this->manager();
        $security = $this->service(SecurityManager::class);

        try {
            $security->saveUser($manager, ['ROLE_MANAGER', 'ROLE_OWNER'], true, $token);
            self::fail('ROLE_OWNER includes ROLE_SUPER_ADMIN.');
        } catch (SecurityChangeException $exception) {
            self::assertSame('core.security.super_admin_only', $exception->getMessage());
        }

        $this->client->loginUser($manager);
        $role = $this->entityManager()->getRepository(Role::class)->findOneBy(['code' => 'ROLE_MANAGER']);
        self::assertInstanceOf(Role::class, $role);
        $crawler = $this->client->request('GET', '/admin/security/roles/' . $role->getId());
        self::assertResponseIsSuccessful();
        self::assertCount(0, $crawler->filter('input[value=ROLE_OWNER]'));
        $this->expectException(SecurityChangeException::class);
        $security->saveRole($role->setParents(['ROLE_ADMIN', 'ROLE_OWNER']), $token);
    }

    public function testRightTakenAwayByAnotherServerIsRefusedWithinAMinute(): void
    {
        $permission = new Permission('product.index')->setRoles(['ROLE_ADMIN']);
        $this->entityManager()->persist($permission);
        $this->entityManager()->flush();
        $clock = new MockClock();
        $model = new SecurityModel($this->entityManager(), new ArrayAdapter(clock: $clock));
        self::assertSame(['ROLE_ADMIN'], $model->rolesFor('product.index'));

        // The other server empties its own cache only
        $this->entityManager()->createQuery('DELETE FROM ' . Permission::class . ' p')->execute();
        $clock->sleep(61);
        $model->reset();

        self::assertNull($model->rolesFor('product.index'));
    }

    public function testBackupCodesCannotBeSearchedFromTheirHashes(): void
    {
        $user = $this->user('codes@example.com');
        $secret = TOTP::generate(new NativeClock(), 20)->getSecret();
        $code = $this->service(TwoFactorManager::class)->enable($user, $secret, self::code($secret))[0] ?? '';
        self::assertMatchesRegularExpression('/^[a-z2-9]{16}$/', $code);

        $this->client->request('GET', '/admin/login');
        $this->client->submitForm('Log in', ['_username' => 'codes@example.com', '_password' => $code]);
        self::assertResponseRedirects('http://localhost/admin/');
    }

    private function impersonationKernel(): void
    {
        self::ensureKernelShutdown();
        $this->client = self::createClient(['environment' => 'test_impersonation']);
        $this->client->disableReboot();
    }

    /**
     * Someone who manages security without being a super admin.
     *
     * @return array{AbstractUser, UsernamePasswordToken}
     */
    private function manager(): array
    {
        $this->entityManager()->persist(new Role()->setCode('ROLE_MANAGER')->setLabel('Manager')->setParents(['ROLE_ADMIN']));
        $this->entityManager()->persist(new Permission(SecurityModel::MANAGE)->setRoles(['ROLE_MANAGER']));
        $manager = $this->account(['ROLE_MANAGER']);
        $this->account(['ROLE_SUPER_ADMIN']);

        return [$manager, new UsernamePasswordToken($manager, 'main', $manager->getRoles())];
    }

    private function user(string $email): AbstractUser
    {
        return $this->service(UserManager::class)->create($email, self::PASSWORD, ['ROLE_ADMIN']);
    }

    /**
     * @return array{AbstractUser, string}
     */
    private function enrolled(string $email): array
    {
        $user = $this->user($email);
        $secret = TOTP::generate(new NativeClock(), 20)->getSecret();
        $user->enableTotp($secret, []);
        $this->entityManager()->flush();

        return [$user, $secret];
    }

    private static function code(string $secret): string
    {
        self::assertNotSame('', $secret);

        return TOTP::createFromSecret($secret, new NativeClock())->now();
    }

    private function reload(AbstractUser $user): AbstractUser
    {
        $this->entityManager()->clear();
        $fresh = $this->entityManager()->find($user::class, $user->getId());
        self::assertInstanceOf(AbstractUser::class, $fresh);

        return $fresh;
    }

    /**
     * @template T of object
     *
     * @param class-string<T> $class
     *
     * @return T
     */
    private function service(string $class): object
    {
        $service = self::getContainer()->get($class);
        self::assertInstanceOf($class, $service);

        return $service;
    }
}

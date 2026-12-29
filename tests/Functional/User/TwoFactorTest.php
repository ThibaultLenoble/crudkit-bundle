<?php

declare(strict_types=1);

namespace CrudKit\Bundle\Tests\Functional\User;

use CrudKit\Bundle\Entity\Audit\AuditEntry;
use CrudKit\Bundle\Entity\User\AbstractUser;
use CrudKit\Bundle\Tests\Functional\TestHelpers;
use CrudKit\Bundle\User\LoginException;
use CrudKit\Bundle\User\LoginVerifier;
use CrudKit\Bundle\User\UserManager;
use OTPHP\TOTP;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Clock\NativeClock;

final class TwoFactorTest extends WebTestCase
{
    use TestHelpers;

    private const string PASSWORD = 'correct horse battery staple 42';

    private KernelBrowser $client;

    protected function setUp(): void
    {
        $this->client = self::createClient();
        $this->client->disableReboot();
    }

    public function testUserEnablesTwoFactorWithACodeFromTheApp(): void
    {
        $user = $this->createUser('enrol@example.com');
        $this->logIn('enrol@example.com');

        $crawler = $this->client->request('GET', '/admin/account/two-factor');
        self::assertResponseIsSuccessful();
        self::assertStringContainsString('no-store', (string) $this->client->getResponse()->headers->get('Cache-Control'));
        $secret = $crawler->filter('[data-totp-secret]')->text();

        // The QR code is drawn by the server, never by a third party
        $qr = (string) $crawler->filter('img[data-totp-qr]')->attr('src');
        self::assertStringStartsWith('data:image/svg+xml;base64,', $qr);
        self::assertStringContainsString('<svg', (string) base64_decode(substr($qr, 26), true));

        $this->client->submitForm('Enable', ['code' => '000000', 'password' => self::PASSWORD]);
        self::assertResponseStatusCodeSame(422);
        self::assertFalse($this->reload($user)->isTotpAuthenticationEnabled());

        $crawler = $this->client->submitForm('Enable', ['code' => self::code($secret), 'password' => self::PASSWORD]);
        self::assertResponseIsSuccessful();
        self::assertCount(10, $crawler->filter('[data-backup-code]'));
        self::assertTrue($this->reload($user)->isTotpAuthenticationEnabled());
    }

    public function testEnablingNeedsTheCsrfToken(): void
    {
        $this->createUser('csrf@example.com');
        $this->logIn('csrf@example.com');

        $this->client->request('POST', '/admin/account/two-factor', ['code' => '123456', '_token' => 'forged']);

        self::assertResponseStatusCodeSame(403);
    }

    public function testAccountPageNeedsToBeLoggedIn(): void
    {
        $this->client->request('GET', '/admin/account/two-factor');

        self::assertResponseRedirects('http://localhost/admin/login');
    }

    public function testPasswordAloneDoesNotOpenTheBackOffice(): void
    {
        $this->enrolledUser('two-step@example.com');

        $this->submitPassword('two-step@example.com');

        // Every back-office page sends to the code form until the code is given
        $this->client->request('GET', '/admin/');
        self::assertResponseRedirects('http://localhost/admin/2fa');
    }

    public function testValidCodeCompletesTheLogin(): void
    {
        $secret = $this->enrolledUser('totp@example.com')[0];

        $this->submitPassword('totp@example.com');
        $this->submitCode(self::code($secret));

        $this->client->request('GET', '/admin/');
        self::assertResponseIsSuccessful();
    }

    public function testWrongCodeIsRefused(): void
    {
        $this->enrolledUser('wrong@example.com');

        $this->submitPassword('wrong@example.com');
        $this->submitCode('000000');

        $this->client->request('GET', '/admin/');
        self::assertResponseRedirects('http://localhost/admin/2fa');
    }

    public function testCodeAloneReplacesThePassword(): void
    {
        $secret = $this->enrolledUser('alone@example.com')[0];

        $this->submitPassword('alone@example.com', self::code($secret));
        self::assertResponseRedirects('http://localhost/admin/');

        $this->client->request('GET', '/admin/');
        self::assertResponseIsSuccessful();
        self::assertSame([['login', 'alone@example.com']], $this->logins());
    }

    public function testCodeOfTheAppIsAcceptedOnce(): void
    {
        $secret = $this->enrolledUser('replay@example.com')[0];
        $code = self::code($secret);
        $this->submitPassword('replay@example.com', $code);
        self::assertResponseRedirects('http://localhost/admin/');

        $this->client->getCookieJar()->clear();
        $this->submitPassword('replay@example.com', $code);

        self::assertResponseRedirects('http://localhost/admin/login');
    }

    public function testBackupCodeAloneWorksOnlyOnce(): void
    {
        $codes = $this->enrolledUser('spare@example.com')[1];
        $this->submitPassword('spare@example.com', $codes[0] ?? '');
        self::assertResponseRedirects('http://localhost/admin/');

        $this->client->getCookieJar()->clear();
        $this->submitPassword('spare@example.com', $codes[0] ?? '');

        self::assertResponseRedirects('http://localhost/admin/login');
    }

    public function testACodeDoesNotReplaceAnOutdatedPasswordHash(): void
    {
        [$secret, , $user] = $this->enrolledUser('legacy@example.com');
        // A hash weaker than the current settings: rehashed at the next login with the password
        $legacy = password_hash(self::PASSWORD, \PASSWORD_BCRYPT, ['cost' => 5]);
        $user->setPassword($legacy);
        $this->entityManager()->flush();

        $this->submitPassword('legacy@example.com', self::code($secret));

        self::assertResponseRedirects('http://localhost/admin/');
        self::assertSame($legacy, $this->reload($user)->getPassword());
    }

    public function testCodesAloneAreThrottledButThePasswordStillWorks(): void
    {
        $secret = $this->enrolledUser('guess@example.com')[0];
        for ($i = 0; $i < 5; ++$i) {
            // One client each: the limit of the account is what stops them
            $this->submitPassword('guess@example.com', '000000', '10.0.0.' . $i);
        }

        $this->submitPassword('guess@example.com', self::code($secret), '10.0.1.1');
        self::assertResponseRedirects('http://localhost/admin/login');

        $this->submitPassword('guess@example.com', self::PASSWORD, '10.0.1.2');
        $this->submitCode(self::code($secret));
        $this->client->request('GET', '/admin/');
        self::assertResponseIsSuccessful();
    }

    public function testCodeOfADisabledAccountIsRefused(): void
    {
        [$secret, , $user] = $this->enrolledUser('closed@example.com');
        $user->setEnabled(false);
        $this->entityManager()->flush();

        $this->submitPassword('closed@example.com', self::code($secret));

        self::assertResponseRedirects('http://localhost/admin/login');
    }

    public function testRequirePasswordRefusesTheCodeAlone(): void
    {
        self::ensureKernelShutdown();
        $this->client = self::createClient(['environment' => 'test_require_password']);
        $this->client->disableReboot();
        $secret = $this->enrolledUser('both@example.com')[0];

        $this->client->request('GET', '/admin/login');
        self::assertSelectorTextSame('label[for=login-password]', 'Password');
        $this->submitPassword('both@example.com', self::code($secret));
        self::assertResponseRedirects('http://localhost/admin/login');

        $verifier = self::getContainer()->get(LoginVerifier::class);
        self::assertInstanceOf(LoginVerifier::class, $verifier);
        try {
            $verifier->verify('both@example.com', '', self::code($secret), '10.1.0.1');
            self::fail('The API must refuse the code alone too.');
        } catch (LoginException $exception) {
            self::assertSame(LoginException::INVALID, $exception->reason);
        }

        $this->submitPassword('both@example.com');
        $this->submitCode(self::code($secret));
        $this->client->request('GET', '/admin/');
        self::assertResponseIsSuccessful();
    }

    public function testLoginIsLoggedOnceTheCodeIsAccepted(): void
    {
        $secret = $this->enrolledUser('audit@example.com')[0];

        $this->submitPassword('audit@example.com');
        self::assertSame([], $this->logins());
        $this->submitCode('000000');
        $this->submitCode(self::code($secret));

        self::assertSame([['login_failure', 'audit@example.com'], ['login', 'audit@example.com']], $this->logins());
    }

    public function testBackupCodeWorksOnlyOnce(): void
    {
        [, $codes, $user] = $this->enrolledUser('backup@example.com');

        $this->submitPassword('backup@example.com');
        $this->submitCode($codes[0] ?? '');
        $this->client->request('GET', '/admin/');
        self::assertResponseIsSuccessful();
        self::assertSame(9, $this->reload($user)->countBackupCodes());

        $this->client->getCookieJar()->clear();
        $this->submitPassword('backup@example.com');
        $this->submitCode($codes[0] ?? '');
        $this->client->request('GET', '/admin/');
        self::assertResponseRedirects('http://localhost/admin/2fa');
    }

    public function testCodesAreThrottledAfterFiveAttempts(): void
    {
        $secret = $this->enrolledUser('brute@example.com')[0];

        $this->submitPassword('brute@example.com');
        for ($i = 0; $i < 5; ++$i) {
            $this->submitCode('000000');
        }

        // Even the right code is refused once the limit is reached
        $this->submitCode(self::code($secret));
        $this->client->request('GET', '/admin/');
        self::assertResponseRedirects('http://localhost/admin/2fa');
    }

    public function testDisablingNeedsAValidCode(): void
    {
        [$secret, , $user] = $this->enrolledUser('disable@example.com');
        $this->submitPassword('disable@example.com');
        $this->submitCode(self::code($secret));

        $this->client->request('GET', '/admin/account/two-factor');
        $this->client->submitForm('Disable', ['code' => '000000']);
        self::assertTrue($this->reload($user)->isTotpAuthenticationEnabled());

        $this->client->request('GET', '/admin/account/two-factor');
        $this->client->submitForm('Disable', ['code' => self::code($secret)]);
        self::assertResponseRedirects('/admin/login', 303);
        self::assertFalse($this->reload($user)->isTotpAuthenticationEnabled());
    }

    /**
     * @return array{string, list<string>, AbstractUser}
     */
    private function enrolledUser(string $email): array
    {
        $user = $this->createUser($email);
        $secret = TOTP::generate(new NativeClock(), 20)->getSecret();
        $codes = ['aaaabbbbcc', 'ddddeeeeff'];
        $user->enableTotp($secret, [...$codes, 'g2g2g2g2g2', 'h3h3h3h3h3', 'j4j4j4j4j4', 'k5k5k5k5k5', 'm6m6m6m6m6', 'n7n7n7n7n7', 'p8p8p8p8p8', 'q9q9q9q9q9']);
        $this->entityManager()->flush();

        return [$secret, $codes, $user];
    }

    private static function code(string $secret): string
    {
        self::assertNotSame('', $secret);

        return TOTP::createFromSecret($secret, new NativeClock())->now();
    }

    private function createUser(string $email): AbstractUser
    {
        $manager = self::getContainer()->get(UserManager::class);
        self::assertInstanceOf(UserManager::class, $manager);

        return $manager->create($email, self::PASSWORD, ['ROLE_ADMIN']);
    }

    private function logIn(string $email): void
    {
        $this->submitPassword($email);
        self::assertResponseRedirects('http://localhost/admin/');
    }

    private function submitPassword(string $email, string $password = self::PASSWORD, string $ip = '127.0.0.1'): void
    {
        $this->client->request('GET', '/admin/login');
        $this->client->submitForm('Log in', ['_username' => $email, '_password' => $password], serverParameters: ['REMOTE_ADDR' => $ip]);
    }

    private function submitCode(string $code): void
    {
        $this->client->request('GET', '/admin/2fa');
        $this->client->submitForm('Verify', ['_auth_code' => $code]);
    }

    /**
     * @return list<array{string, ?string}> action and author of the login lines of the activity log
     */
    private function logins(): array
    {
        $entries = $this->entityManager()->getRepository(AuditEntry::class)->findBy(['entityType' => null], ['id' => 'ASC']);

        return array_map(static fn (AuditEntry $entry): array => [$entry->getAction()->value, $entry->getActor()], $entries);
    }

    private function reload(AbstractUser $user): AbstractUser
    {
        $this->entityManager()->clear();
        $fresh = $this->entityManager()->find($user::class, $user->getId());
        self::assertInstanceOf(AbstractUser::class, $fresh);

        return $fresh;
    }
}

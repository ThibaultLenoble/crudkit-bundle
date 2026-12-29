<?php

declare(strict_types=1);

namespace CrudKit\Bundle\Tests\Functional\Api;

use CrudKit\Bundle\Api\ApiTokenManager;
use CrudKit\Bundle\Entity\User\AbstractUser;
use CrudKit\Bundle\Tests\App\Entity\User;
use OTPHP\TOTP;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\Clock\NativeClock;
use Symfony\Component\Mime\Email;
use Symfony\Component\Routing\RouterInterface;

final class ApiAuthTest extends HeadlessApiTestCase
{
    public function testLoginGivesATokenThatOpensTheAccount(): void
    {
        $user = $this->user();

        $data = $this->call('POST', '/login', ['email' => strtoupper($user->getEmail()), 'password' => self::PASSWORD]);

        self::assertResponseIsSuccessful();
        self::assertStringContainsString('no-store', (string) $this->client->getResponse()->headers->get('Cache-Control'));
        self::assertSame([], $this->client->getResponse()->headers->getCookies());
        self::assertIsString($data['token'] ?? null);
        self::assertIsString($data['expires_at'] ?? null);
        $account = $this->call('GET', '/account', token: $data['token']);
        self::assertResponseIsSuccessful();
        self::assertSame([$user->getEmail(), ['ROLE_USER'], false], [$account['email'] ?? null, $account['roles'] ?? null, $account['two_factor'] ?? null]);
        self::assertArrayNotHasKey('password', $account);
    }

    public function testRefusalsAreAllTheSame(): void
    {
        $user = $this->user();
        $disabled = $this->user()->setEnabled(false);
        [$enrolled] = $this->enrolled();
        $this->entityManager()->flush();

        $answers = [
            $this->call('POST', '/login', ['email' => $user->getEmail(), 'password' => 'wrong']),
            $this->call('POST', '/login', ['email' => 'nobody@example.com', 'password' => self::PASSWORD]),
            $this->call('POST', '/login', ['email' => $disabled->getEmail(), 'password' => self::PASSWORD]),
            $this->call('POST', '/login', ['email' => $enrolled->getEmail(), 'password' => 'wrong']),
            $this->call('POST', '/login', ['email' => $enrolled->getEmail(), 'code' => '000000']),
            $this->call('POST', '/login', ['email' => $user->getEmail(), 'code' => '000000']),
            $this->call('POST', '/login', ['email' => $user->getEmail()]),
        ];

        self::assertResponseStatusCodeSame(401);
        self::assertCount(1, array_unique($answers, \SORT_REGULAR));
        self::assertFalse($answers[0]['code_required'] ?? null);
    }

    public function testLoginIsThrottled(): void
    {
        $user = $this->user();
        for ($i = 0; $i < 5; ++$i) {
            $this->call('POST', '/login', ['email' => $user->getEmail(), 'password' => 'wrong']);
            self::assertResponseStatusCodeSame(401);
        }

        $this->call('POST', '/login', ['email' => $user->getEmail(), 'password' => self::PASSWORD]);

        self::assertResponseStatusCodeSame(429);
    }

    public function testCodeReplacesThePassword(): void
    {
        [$user, $secret] = $this->enrolled();

        $data = $this->call('POST', '/login', ['email' => $user->getEmail(), 'code' => self::code($secret)]);
        self::assertResponseIsSuccessful();
        self::assertIsString($data['token'] ?? null);

        // The same code, seen over the shoulder, opens nothing
        $this->call('POST', '/login', ['email' => $user->getEmail(), 'code' => self::code($secret)]);
        self::assertResponseStatusCodeSame(401);
    }

    public function testPasswordAloneAsksForTheCode(): void
    {
        [$user, $secret] = $this->enrolled();

        $data = $this->call('POST', '/login', ['email' => $user->getEmail(), 'password' => self::PASSWORD]);
        self::assertResponseStatusCodeSame(401);
        self::assertTrue($data['code_required'] ?? null);
        self::assertArrayNotHasKey('token', $data);

        $this->call('POST', '/login', ['email' => $user->getEmail(), 'password' => self::PASSWORD, 'code' => '000000']);
        self::assertResponseStatusCodeSame(401);
        $this->call('POST', '/login', ['email' => $user->getEmail(), 'password' => self::PASSWORD, 'code' => self::code($secret)]);
        self::assertResponseIsSuccessful();
    }

    public function testRegistrationOpensAnAccountWithoutRoles(): void
    {
        $email = bin2hex(random_bytes(6)) . '@example.com';

        $this->call('POST', '/account/register', ['email' => $email, 'locale' => 'fr', 'roles' => ['ROLE_SUPER_ADMIN']]);
        self::assertResponseStatusCodeSame(202);
        $token = $this->tokenFromEmail('Confirmez votre inscription');
        $user = $this->entityManager()->getRepository(User::class)->findOneBy(['email' => $email]);
        self::assertInstanceOf(User::class, $user);
        self::assertSame(['ROLE_USER'], $user->getRoles());

        // Nothing opens it before the password is chosen
        $this->call('POST', '/login', ['email' => $email, 'password' => '']);
        self::assertResponseStatusCodeSame(401);

        $problem = $this->call('POST', '/password/reset', ['token' => $token, 'password' => 'short']);
        self::assertResponseStatusCodeSame(422);
        self::assertStringContainsString('"field":"password"', json_encode($problem, \JSON_THROW_ON_ERROR));
        $this->call('POST', '/password/reset', ['token' => $token, 'password' => self::PASSWORD]);
        self::assertResponseStatusCodeSame(204);
        $this->logIn($user);

        // The link works once
        $this->call('POST', '/password/reset', ['token' => $token, 'password' => self::NEW_PASSWORD]);
        self::assertResponseStatusCodeSame(422);
    }

    public function testRegistrationDoesNotTellThatAnAddressIsTaken(): void
    {
        $user = $this->user();

        $answer = $this->call('POST', '/account/register', ['email' => $user->getEmail()]);

        self::assertResponseStatusCodeSame(202);
        self::assertSame([], $answer);
        // Its owner learns it, by e-mail
        $this->tokenFromEmail('Reset your password');
        self::assertSame(1, $this->entityManager()->getRepository(User::class)->count(['email' => $user->getEmail()]));
    }

    public function testMalformedAddressIsRefused(): void
    {
        $this->call('POST', '/account/register', ['email' => 'not an address']);

        self::assertResponseStatusCodeSame(422);
        self::assertNull(self::getMailerMessage());
    }

    public function testOverlongAddressIsRefusedBeforeItIsParsed(): void
    {
        $email = 'a@' . str_repeat('é', 5000) . '.example';

        $this->call('POST', '/account/register', ['email' => $email]);
        self::assertResponseStatusCodeSame(422);
        $this->call('POST', '/password/forgot', ['email' => $email]);
        self::assertResponseStatusCodeSame(202);
        self::assertNull(self::getMailerMessage());
    }

    public function testForgottenPasswordAnswersTheSameForAnyAddress(): void
    {
        $this->call('POST', '/password/forgot', ['email' => 'nobody@example.com']);
        self::assertResponseStatusCodeSame(202);
        self::assertNull(self::getMailerMessage());

        $this->call('POST', '/password/forgot', ['email' => $this->user()->getEmail()]);
        self::assertResponseStatusCodeSame(202);
        $this->tokenFromEmail('Reset your password');
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function accountCalls(): iterable
    {
        yield 'account' => ['GET', '/account'];
        yield 'preferences' => ['PATCH', '/account'];
        yield 'password' => ['POST', '/account/password'];
        yield 'logout' => ['POST', '/account/logout'];
        yield 'sessions' => ['POST', '/account/sessions/close-others'];
        yield 'tokens' => ['GET', '/account/tokens'];
        yield 'two-factor start' => ['POST', '/account/two-factor/start'];
        yield 'two-factor enable' => ['POST', '/account/two-factor/enable'];
        yield 'two-factor disable' => ['POST', '/account/two-factor/disable'];
    }

    #[DataProvider('accountCalls')]
    public function testAccountNeedsAToken(string $method, string $url): void
    {
        $this->call($method, $url, []);

        self::assertResponseStatusCodeSame(401);
    }

    public function testPersonalTokenDoesNotTouchTheSecurityOfTheAccount(): void
    {
        $user = $this->user();
        $tokens = self::getContainer()->get(ApiTokenManager::class);
        self::assertInstanceOf(ApiTokenManager::class, $tokens);
        [$stored, $plain] = $tokens->create($user, 'ERP');

        $this->call('GET', '/account', token: $plain);
        self::assertResponseIsSuccessful();
        foreach (['password', 'sessions/close-others', 'two-factor/start', 'two-factor/disable', 'logout'] as $path) {
            $this->call('POST', '/account/' . $path, ['current' => self::PASSWORD, 'password' => self::NEW_PASSWORD], $plain);
            self::assertResponseStatusCodeSame(403, $path);
        }
        $this->call('DELETE', '/account/tokens/' . $stored->getId(), token: $plain);
        self::assertResponseStatusCodeSame(403);
    }

    public function testPasswordChangeEndsEveryLogin(): void
    {
        $user = $this->user();
        $token = $this->logIn($user);
        $other = $this->logIn($user);

        $this->call('POST', '/account/password', ['current' => 'wrong', 'password' => self::NEW_PASSWORD], $token);
        self::assertResponseStatusCodeSame(422);
        $data = $this->call('POST', '/account/password', ['current' => self::PASSWORD, 'password' => self::NEW_PASSWORD], $token);
        self::assertResponseIsSuccessful();

        foreach ([$token, $other] as $old) {
            $this->call('GET', '/account', token: $old);
            self::assertResponseStatusCodeSame(401);
        }
        self::assertIsString($data['token'] ?? null);
        $this->call('GET', '/account', token: $data['token']);
        self::assertResponseIsSuccessful();
        $this->logIn($user, self::NEW_PASSWORD);
    }

    public function testLogoutAndCloseOthers(): void
    {
        $user = $this->user();
        [$first, $second, $third] = [$this->logIn($user), $this->logIn($user), $this->logIn($user)];

        $this->call('POST', '/account/logout', token: $first);
        self::assertResponseStatusCodeSame(204);
        $this->call('GET', '/account', token: $first);
        self::assertResponseStatusCodeSame(401);

        $this->call('POST', '/account/sessions/close-others', token: $second);
        self::assertResponseStatusCodeSame(204);
        $this->call('GET', '/account', token: $third);
        self::assertResponseStatusCodeSame(401);
        $list = $this->call('GET', '/account/tokens', token: $second);
        self::assertIsArray($list['items'] ?? null);
        self::assertCount(1, $list['items']);
        self::assertStringNotContainsString($second, json_encode($list, \JSON_THROW_ON_ERROR));
    }

    public function testTokenOfSomeoneElseIsNotFound(): void
    {
        $other = $this->user();
        $tokens = self::getContainer()->get(ApiTokenManager::class);
        self::assertInstanceOf(ApiTokenManager::class, $tokens);
        [$stored] = $tokens->create($other, 'ERP');

        $this->call('DELETE', '/account/tokens/' . $stored->getId(), token: $this->logIn($this->user()));

        self::assertResponseStatusCodeSame(404);
        self::assertCount(1, $tokens->forUser($other));
    }

    public function testPreferencesTakeTheLocaleOnly(): void
    {
        $user = $this->user();
        $token = $this->logIn($user);

        self::assertSame('fr', $this->call('PATCH', '/account', ['locale' => 'fr'], $token)['locale'] ?? null);
        $this->call('PATCH', '/account', ['locale' => 'xx'], $token);
        self::assertResponseStatusCodeSame(422);
        $this->call('PATCH', '/account', ['roles' => ['ROLE_SUPER_ADMIN']], $token);
        self::assertResponseStatusCodeSame(422);
        self::assertSame(['ROLE_USER'], $this->call('GET', '/account', token: $token)['roles'] ?? null);
        // No session, even for a user with a language
        $this->logIn($user);
        self::assertSame([], $this->client->getResponse()->headers->getCookies());
    }

    public function testTwoFactorIsTurnedOnAndOff(): void
    {
        $user = $this->user();
        $token = $this->logIn($user);
        $other = $this->logIn($user);

        $this->call('POST', '/account/two-factor/start', ['password' => 'wrong'], $token);
        self::assertResponseStatusCodeSame(422);
        $start = $this->call('POST', '/account/two-factor/start', ['password' => self::PASSWORD], $token);
        self::assertResponseIsSuccessful();
        $secret = $start['secret'] ?? null;
        self::assertIsString($secret);

        $this->call('POST', '/account/two-factor/enable', ['code' => '000000'], $token);
        self::assertResponseStatusCodeSame(422);
        $data = $this->call('POST', '/account/two-factor/enable', ['code' => self::code($secret)], $token);
        self::assertResponseIsSuccessful();
        self::assertIsArray($data['backup_codes'] ?? null);
        self::assertCount(10, $data['backup_codes']);

        // The other logins end, this one goes on
        $this->call('GET', '/account', token: $other);
        self::assertResponseStatusCodeSame(401);
        self::assertTrue($this->call('GET', '/account', token: $token)['two_factor'] ?? null);

        $this->call('POST', '/account/two-factor/disable', ['code' => '000000'], $token);
        self::assertResponseStatusCodeSame(422);
        $this->call('POST', '/account/two-factor/disable', ['code' => self::code($secret)], $token);
        self::assertResponseStatusCodeSame(204);
        self::assertFalse($this->call('GET', '/account', token: $token)['two_factor'] ?? null);
    }

    public function testRoutesDoNotExistUnlessEnabled(): void
    {
        self::ensureKernelShutdown();
        $client = self::createClient();
        $client->loginUser($this->account(['ROLE_SUPER_ADMIN', 'ROLE_API']));
        $router = self::getContainer()->get('router');
        self::assertInstanceOf(RouterInterface::class, $router);

        self::assertNull($router->getRouteCollection()->get('core_api_login'));
        self::assertNull($router->getRouteCollection()->get('core_api_register'));
        self::assertNull($router->getRouteCollection()->get('core_api_account'));
    }

    /**
     * @return array{AbstractUser, string}
     */
    private function enrolled(): array
    {
        $user = $this->user();
        $secret = TOTP::generate(new NativeClock(), 20)->getSecret();
        $user->enableTotp($secret, ['aaaabbbbcc']);
        $this->entityManager()->flush();

        return [$user, $secret];
    }

    private function tokenFromEmail(string $subject): string
    {
        $email = self::getMailerMessage();
        self::assertInstanceOf(Email::class, $email);
        self::assertSame($subject, $email->getSubject());
        self::assertSame(1, preg_match('#https://app\.example\.com/reset\?token=([A-Za-z0-9_-]{43})\s#', (string) $email->getTextBody(), $matches));

        return $matches[1];
    }
}

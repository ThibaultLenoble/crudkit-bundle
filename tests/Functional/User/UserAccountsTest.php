<?php

declare(strict_types=1);

namespace CrudKit\Bundle\Tests\Functional\User;

use CrudKit\Bundle\Access\SecurityModel;
use CrudKit\Bundle\Api\ApiTokenManager;
use CrudKit\Bundle\Entity\Access\Permission;
use CrudKit\Bundle\Entity\Access\Role;
use CrudKit\Bundle\Entity\Api\ApiToken;
use CrudKit\Bundle\Entity\User\AbstractUser;
use CrudKit\Bundle\Tests\App\Entity\User;
use CrudKit\Bundle\Tests\App\HttpClient\LeakedPasswords;
use CrudKit\Bundle\Tests\Functional\TestHelpers;
use CrudKit\Bundle\User\InvalidUserException;
use CrudKit\Bundle\User\UserManager;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\Mime\Email;
use Symfony\Contracts\Cache\CacheInterface;

/**
 * Invitations, breached passwords, my API tokens and my other sessions.
 */
final class UserAccountsTest extends WebTestCase
{
    use TestHelpers;

    private const string PASSWORD = 'correct horse battery staple 42';

    private KernelBrowser $client;

    protected function setUp(): void
    {
        $this->client = self::createClient();
        $this->clearCache();
    }

    protected function tearDown(): void
    {
        $this->clearCache();
        parent::tearDown();
    }

    public function testInvitedPersonChoosesThePasswordThenLogsIn(): void
    {
        $this->entityManager()->persist(new Role()->setCode('ROLE_EDITOR')->setLabel('Editor'));
        $this->entityManager()->flush();
        $this->clearCache();
        $this->client->loginUser($this->account(['ROLE_SUPER_ADMIN']));

        $crawler = $this->client->request('GET', '/admin/security/users/invite');
        $before = \count(self::getMailerMessages());
        // One checkbox per role, all named invite_user[roles][]: posted by hand
        $token = (string) $crawler->filter('input[name="invite_user[_token]"]')->attr('value');
        $this->client->request('POST', '/admin/security/users/invite', ['invite_user' => ['email' => 'new.person@example.com', 'roles' => ['ROLE_EDITOR'], '_token' => $token]]);

        self::assertResponseRedirects('/admin/security/users', 303);
        $invited = $this->find('new.person@example.com');
        self::assertSame(['ROLE_EDITOR', 'ROLE_USER'], $invited->getRoles());
        self::assertSame('', $invited->getPassword());

        // Before the link: no password opens the account
        $this->client->getCookieJar()->clear();
        $this->logInWith('new.person@example.com', self::PASSWORD);
        self::assertResponseRedirects('http://localhost/admin/login');

        $this->client->request('GET', $this->link($before));
        $this->client->followRedirect();
        $this->client->submitForm('Change the password', ['reset_password[password][first]' => self::PASSWORD, 'reset_password[password][second]' => self::PASSWORD]);
        self::assertResponseRedirects();

        $this->logInWith('new.person@example.com', self::PASSWORD);
        self::assertResponseRedirects('http://localhost/admin/');
    }

    public function testInvitationNeedsTheManagePermission(): void
    {
        $this->client->loginUser($this->account(['ROLE_ADMIN']));

        $this->client->request('GET', '/admin/security/users/invite');
        self::assertResponseStatusCodeSame(403);
    }

    public function testOnlyASuperAdminInvitesASuperAdmin(): void
    {
        $this->entityManager()->persist(new Role()->setCode('ROLE_SECURITY')->setLabel('Security')->setParents(['ROLE_ADMIN']));
        $this->entityManager()->persist(new Permission(SecurityModel::MANAGE)->setRoles(['ROLE_SECURITY']));
        $this->entityManager()->flush();
        $this->clearCache();
        $this->client->loginUser($this->account(['ROLE_SECURITY']));

        $crawler = $this->client->request('GET', '/admin/security/users/invite');
        self::assertCount(0, $crawler->filter('input[value="ROLE_SUPER_ADMIN"]'));

        $token = (string) $crawler->filter('input[name="invite_user[_token]"]')->attr('value');
        $this->client->request('POST', '/admin/security/users/invite', ['invite_user' => ['email' => 'boss@example.com', 'roles' => ['ROLE_SUPER_ADMIN'], '_token' => $token]]);

        self::assertResponseStatusCodeSame(422);
        self::assertNull($this->entityManager()->getRepository(User::class)->findOneBy(['email' => 'boss@example.com']));
    }

    public function testInvitationOfATakenAddressIsRefused(): void
    {
        $this->account([], 'taken@example.com');
        $this->client->loginUser($this->account(['ROLE_SUPER_ADMIN']));
        $before = \count(self::getMailerMessages());

        $this->client->request('GET', '/admin/security/users/invite');
        $this->client->submitForm('Send the invitation', ['invite_user[email]' => 'taken@example.com']);

        self::assertResponseStatusCodeSame(422);
        self::assertCount($before, self::getMailerMessages());
    }

    public function testInviteCommandSendsTheLink(): void
    {
        $before = \count(self::getMailerMessages());
        $tester = new CommandTester(new Application(self::$kernel ?? throw new \LogicException('No kernel'))->find('core:user:invite'));

        $tester->execute(['email' => 'cli@example.com', '--role' => ['ROLE_ADMIN']]);

        $tester->assertCommandIsSuccessful();
        self::assertSame('', $this->find('cli@example.com')->getPassword());
        self::assertStringStartsWith('/admin/password/reset/', $this->link($before));
    }

    public function testInviteCommandRefusesAnInvalidRoleOrATakenAddress(): void
    {
        $before = \count(self::getMailerMessages());
        $this->account(['ROLE_ADMIN'], 'taken@example.com');
        $tester = new CommandTester(new Application(self::$kernel ?? throw new \LogicException('No kernel'))->find('core:user:invite'));

        self::assertSame(Command::INVALID, $tester->execute(['email' => 'new@example.com', '--role' => ['admin']]));
        self::assertSame(Command::FAILURE, $tester->execute(['email' => 'taken@example.com']));

        self::assertCount($before, self::getMailerMessages());
    }

    public function testBreachedPasswordIsRefusedWhereverOneIsChosen(): void
    {
        try {
            $this->users()->create('leak@example.com', LeakedPasswords::LEAKED);
            self::fail('A breached password was accepted.');
        } catch (InvalidUserException $exception) {
            self::assertStringContainsString('data breach', $exception->getMessage());
        }

        $user = $this->users()->create('safe@example.com', self::PASSWORD, ['ROLE_ADMIN']);
        $this->client->loginUser($user);
        $this->client->request('GET', '/admin/account');
        $this->client->submitForm('Change the password', [
            'change_password[current]' => self::PASSWORD,
            'change_password[password][first]' => LeakedPasswords::LEAKED,
            'change_password[password][second]' => LeakedPasswords::LEAKED,
        ]);

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('#password', 'data breach');
    }

    public function testMyTokensAreListedAndRevoked(): void
    {
        $user = $this->account(['ROLE_ADMIN']);
        $this->tokens()->create($user, 'ERP sync');
        $this->client->loginUser($user);

        $crawler = $this->client->request('GET', '/admin/account');
        self::assertSelectorTextContains('#tokens', 'ERP sync');

        $this->client->submit($crawler->filter('#tokens form')->form());

        self::assertResponseRedirects('/admin/account', 303);
        self::assertSame([], $this->tokens()->forUser($user));
    }

    public function testTokenOfSomeoneElseCannotBeRevoked(): void
    {
        [$token] = $this->tokens()->create($this->account(['ROLE_ADMIN']), 'Not mine');
        $this->client->loginUser($this->account(['ROLE_ADMIN']));

        $this->client->request('POST', '/admin/account/tokens/' . $token->getId() . '/revoke', ['_token' => 'anything']);

        self::assertResponseStatusCodeSame(404);
        $this->entityManager()->clear();
        self::assertNotNull($this->entityManager()->find(ApiToken::class, $token->getId()));
    }

    public function testRevocationNeedsTheCsrfToken(): void
    {
        $user = $this->account(['ROLE_ADMIN']);
        [$token] = $this->tokens()->create($user, 'Mine');
        $this->client->loginUser($user);

        $this->client->request('POST', '/admin/account/tokens/' . $token->getId() . '/revoke', ['_token' => 'forged']);

        self::assertResponseStatusCodeSame(403);
        self::assertCount(1, $this->tokens()->forUser($user));
    }

    public function testClosingMyOtherSessionsKeepsThisOne(): void
    {
        $this->users()->create('sessions@example.com', self::PASSWORD, ['ROLE_ADMIN']);
        $this->logInWith('sessions@example.com', self::PASSWORD);
        $other = clone $this->client->getCookieJar();

        // A second browser
        $this->client->getCookieJar()->clear();
        $this->logInWith('sessions@example.com', self::PASSWORD);
        $crawler = $this->client->request('GET', '/admin/account');
        $this->client->submit($crawler->filter('#sessions form')->form());
        self::assertResponseRedirects('/admin/account', 303);

        $this->client->request('GET', '/admin/');
        self::assertResponseIsSuccessful();

        // The first browser is logged out
        $mine = clone $this->client->getCookieJar();
        $this->client->getCookieJar()->clear();
        foreach ($other->all() as $cookie) {
            $this->client->getCookieJar()->set($cookie);
        }
        $this->client->request('GET', '/admin/');
        self::assertResponseRedirects('http://localhost/admin/login');
        self::assertNotEmpty($mine->all());
    }

    public function testClosingSessionsNeedsTheCsrfToken(): void
    {
        $user = $this->account(['ROLE_ADMIN']);
        $this->client->loginUser($user);

        $this->client->request('POST', '/admin/account/sessions/close-others', ['_token' => 'forged']);

        self::assertResponseStatusCodeSame(403);
    }

    private function logInWith(string $email, string $password): void
    {
        $this->client->request('GET', '/admin/login');
        $this->client->submitForm('Log in', ['_username' => $email, '_password' => $password]);
    }

    /**
     * Path of the link of the last e-mail sent since $before.
     */
    private function link(int $before): string
    {
        $sent = array_values(array_filter(\array_slice(self::getMailerMessages(), $before), static fn (object $message): bool => $message instanceof Email));
        $email = end($sent);
        self::assertInstanceOf(Email::class, $email);
        self::assertSame(1, preg_match('#http://localhost(/admin/password/reset/[A-Za-z0-9_-]{43})#', (string) $email->getTextBody(), $match));

        return $match[1];
    }

    private function find(string $email): AbstractUser
    {
        $this->entityManager()->clear();
        $user = $this->entityManager()->getRepository(User::class)->findOneBy(['email' => $email]);
        self::assertInstanceOf(AbstractUser::class, $user);

        return $user;
    }

    private function users(): UserManager
    {
        $users = self::getContainer()->get(UserManager::class);
        self::assertInstanceOf(UserManager::class, $users);

        return $users;
    }

    private function tokens(): ApiTokenManager
    {
        $tokens = self::getContainer()->get(ApiTokenManager::class);
        self::assertInstanceOf(ApiTokenManager::class, $tokens);

        return $tokens;
    }

    private function clearCache(): void
    {
        $cache = self::getContainer()->get(SecurityModel::CACHE_POOL);
        self::assertInstanceOf(CacheInterface::class, $cache);
        $cache->delete('model');
    }
}

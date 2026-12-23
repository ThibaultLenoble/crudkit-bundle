<?php

declare(strict_types=1);

namespace Tlenoble\CoreBundle\Tests\Functional\User;

use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Tlenoble\CoreBundle\Entity\User\AbstractUser;
use Tlenoble\CoreBundle\User\UserManager;

final class LoginTest extends WebTestCase
{
    private const string PASSWORD = 'correct horse battery staple 42';

    public function testBackOfficeRedirectsAnonymousVisitorsToTheLogin(): void
    {
        $client = self::createClient();
        $client->request('GET', '/admin/');

        self::assertResponseRedirects('http://localhost/admin/login');
    }

    public function testLoginPageIsNeverCached(): void
    {
        $client = self::createClient();
        $client->request('GET', '/admin/login');

        self::assertResponseIsSuccessful();
        $cacheControl = (string) $client->getResponse()->headers->get('Cache-Control');
        self::assertStringContainsString('no-store', $cacheControl);
        self::assertStringContainsString('private', $cacheControl);
        self::assertResponseHeaderSame('X-Robots-Tag', 'noindex, nofollow');
    }

    public function testAdminLogsInAndReachesTheBackOffice(): void
    {
        $client = self::createClient();
        $this->createUser('admin@example.com', ['ROLE_ADMIN']);

        $this->submitLogin($client, 'admin@example.com', self::PASSWORD);

        self::assertResponseRedirects('http://localhost/admin/');
        $client->followRedirect();
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('main', 'admin@example.com');
    }

    public function testSessionIdChangesOnLogin(): void
    {
        $client = self::createClient();
        $this->createUser('fixation@example.com', ['ROLE_ADMIN']);
        $client->request('GET', '/admin/login');
        $before = $client->getCookieJar()->get('MOCKSESSID')?->getValue();

        $this->submitLogin($client, 'fixation@example.com', self::PASSWORD);

        self::assertNotSame($before, $client->getCookieJar()->get('MOCKSESSID')?->getValue());
    }

    public function testWrongPasswordAndUnknownEmailGiveTheSameAnswer(): void
    {
        $client = self::createClient();
        $this->createUser('known@example.com');

        $this->submitLogin($client, 'known@example.com', 'wrong password, long enough');
        $client->followRedirect();
        $wrongPassword = [$client->getResponse()->getStatusCode(), $client->getCrawler()->filter('[role=alert]')->text()];

        $this->submitLogin($client, 'unknown@example.com', 'wrong password, long enough');
        $client->followRedirect();
        $unknownEmail = [$client->getResponse()->getStatusCode(), $client->getCrawler()->filter('[role=alert]')->text()];

        self::assertSame([401, 'Invalid e-mail or password.'], $wrongPassword);
        self::assertSame($wrongPassword, $unknownEmail);
    }

    public function testDisabledAccountGetsTheSameAnswerAsAWrongPassword(): void
    {
        $client = self::createClient();
        $this->createUser('disabled@example.com', ['ROLE_ADMIN'])->setEnabled(false);
        $this->flush();

        $this->submitLogin($client, 'disabled@example.com', self::PASSWORD);
        $client->followRedirect();

        self::assertResponseStatusCodeSame(401);
        self::assertSelectorTextSame('[role=alert]', 'Invalid e-mail or password.');
    }

    public function testLoginWithoutCsrfTokenIsRefused(): void
    {
        $client = self::createClient();
        $this->createUser('csrf@example.com', ['ROLE_ADMIN']);

        $client->request('POST', '/admin/login', ['_username' => 'csrf@example.com', '_password' => self::PASSWORD]);
        $client->followRedirect();

        self::assertResponseStatusCodeSame(401);
        $client->request('GET', '/admin/');
        self::assertResponseRedirects('http://localhost/admin/login');
    }

    public function testUserWithoutTheAdminRoleIsForbidden(): void
    {
        $client = self::createClient();
        $this->createUser('member@example.com');

        $this->submitLogin($client, 'member@example.com', self::PASSWORD);
        $client->request('GET', '/admin/');

        self::assertResponseStatusCodeSame(403);
    }

    public function testLoginIsThrottledAfterFiveFailures(): void
    {
        $client = self::createClient();
        $client->disableReboot();
        $this->createUser('target@example.com', ['ROLE_ADMIN']);

        for ($attempt = 1; $attempt <= 5; ++$attempt) {
            $this->submitLogin($client, 'target@example.com', 'wrong password number ' . $attempt);
        }
        // Even the right password is refused now
        $this->submitLogin($client, 'target@example.com', self::PASSWORD);
        $client->followRedirect();

        self::assertResponseStatusCodeSame(429);
        self::assertSelectorTextContains('[role=alert]', 'Too many attempts');
    }

    public function testLogoutNeedsTheCsrfToken(): void
    {
        $client = self::createClient();
        $this->createUser('logout@example.com', ['ROLE_ADMIN']);
        $this->submitLogin($client, 'logout@example.com', self::PASSWORD);

        // A forged link without token does not log out
        $client->request('GET', '/admin/logout');
        $client->request('GET', '/admin/');
        self::assertResponseIsSuccessful();

        $client->click($client->getCrawler()->selectLink('Log out')->link());
        $client->request('GET', '/admin/');
        self::assertResponseRedirects('http://localhost/admin/login');
    }

    private function submitLogin(KernelBrowser $client, string $email, string $password): void
    {
        $client->request('GET', '/admin/login');
        $client->submitForm('Log in', ['_username' => $email, '_password' => $password]);
    }

    /**
     * @param list<string> $roles
     */
    private function createUser(string $email, array $roles = []): AbstractUser
    {
        $manager = self::getContainer()->get(UserManager::class);
        self::assertInstanceOf(UserManager::class, $manager);

        return $manager->create($email, self::PASSWORD, $roles);
    }

    private function flush(): void
    {
        $entityManager = self::getContainer()->get('doctrine.orm.entity_manager');
        self::assertInstanceOf(EntityManagerInterface::class, $entityManager);
        $entityManager->flush();
    }
}

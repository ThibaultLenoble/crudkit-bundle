<?php

declare(strict_types=1);

namespace Tlenoble\CoreBundle\Tests\Functional\Security;

use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Tlenoble\CoreBundle\User\InvalidUserException;
use Tlenoble\CoreBundle\User\UserManager;

final class UserLocaleTest extends WebTestCase
{
    private const string PASSWORD = 'correct horse battery staple 42';

    public function testInterfaceFollowsTheLanguageOfTheUser(): void
    {
        $client = self::createClient();
        $this->manager()->create('marie@example.com', self::PASSWORD, ['ROLE_ADMIN'], 'fr');

        $this->logIn($client, 'marie@example.com');
        $client->request('GET', '/admin/');

        self::assertSelectorTextContains('main', 'Connecté en tant que marie@example.com');
        self::assertSelectorExists('html[lang=fr]');
    }

    public function testUserWithoutLanguageGetsTheDefault(): void
    {
        $client = self::createClient();
        $this->manager()->create('john@example.com', self::PASSWORD, ['ROLE_ADMIN']);

        $this->logIn($client, 'john@example.com');
        $client->request('GET', '/admin/');

        self::assertSelectorTextContains('main', 'Signed in as john@example.com');
    }

    public function testLanguageNotEnabledInTheApplicationIsIgnored(): void
    {
        $client = self::createClient();
        $this->manager()->create('hans@example.com', self::PASSWORD, ['ROLE_ADMIN'], 'de');

        $this->logIn($client, 'hans@example.com');
        $client->request('GET', '/admin/');

        self::assertSelectorTextContains('main', 'Signed in as hans@example.com');
    }

    public function testInvalidLanguageIsRefused(): void
    {
        self::bootKernel();

        $this->expectException(InvalidUserException::class);

        $this->manager()->create('x@example.com', self::PASSWORD, [], 'not a locale');
    }

    private function logIn(KernelBrowser $client, string $email): void
    {
        $client->request('GET', '/admin/login');
        $client->submitForm('Log in', ['_username' => $email, '_password' => self::PASSWORD]);
    }

    private function manager(): UserManager
    {
        $manager = self::getContainer()->get(UserManager::class);
        self::assertInstanceOf(UserManager::class, $manager);

        return $manager;
    }
}

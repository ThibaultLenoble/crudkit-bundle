<?php

declare(strict_types=1);

namespace Tlenoble\CoreBundle\Tests\Functional\Interface;

use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Tlenoble\CoreBundle\Tests\App\Entity\User;

final class AccountTest extends WebTestCase
{
    private const string PASSWORD = 'correct horse battery staple 42';
    private const string NEW_PASSWORD = 'another long passphrase for tests 7';

    private KernelBrowser $client;
    private User $user;

    protected function setUp(): void
    {
        $this->client = self::createClient();
        $this->user = new User()->setEmail(bin2hex(random_bytes(5)) . '@example.com')->setRoles(['ROLE_ADMIN']);
        $hasher = self::getContainer()->get(UserPasswordHasherInterface::class);
        self::assertInstanceOf(UserPasswordHasherInterface::class, $hasher);
        $this->user->setPassword($hasher->hashPassword($this->user, self::PASSWORD));
        $this->entityManager()->persist($this->user);
        $this->entityManager()->flush();
    }

    public function testAnonymousVisitorIsSentToTheLogin(): void
    {
        $this->client->request('GET', '/admin/account');

        self::assertResponseRedirects('/admin/login');
    }

    public function testLanguageIsSavedAndAppliedToTheInterface(): void
    {
        $this->client->loginUser($this->user);
        $this->client->request('GET', '/admin/account');
        self::assertResponseIsSuccessful();
        self::assertStringContainsString('no-store', (string) $this->client->getResponse()->headers->get('Cache-Control'));

        $this->client->submitForm('Save', ['preferences[locale]' => 'fr']);
        self::assertResponseRedirects('/admin/account', 303);

        $crawler = $this->client->followRedirect();
        self::assertSame('fr', $crawler->filter('html')->attr('lang'));
        self::assertSame('Mon compte', trim($crawler->filter('h1')->text()));
        self::assertSame('fr', $this->reloadUser()->getLocale());
    }

    public function testLanguageOutsideTheEnabledOnesIsRefused(): void
    {
        $this->client->loginUser($this->user);
        $crawler = $this->client->request('GET', '/admin/account');
        $token = (string) $crawler->filter('input[name="preferences[_token]"]')->attr('value');

        $this->client->request('POST', '/admin/account', ['preferences' => ['locale' => 'de', '_token' => $token]]);

        self::assertResponseStatusCodeSame(422);
        self::assertNull($this->reloadUser()->getLocale());
    }

    public function testPreferencesWithoutTheCsrfTokenAreRefused(): void
    {
        $this->client->loginUser($this->user);

        $this->client->request('POST', '/admin/account', ['preferences' => ['locale' => 'fr', '_token' => 'forged']]);

        self::assertResponseStatusCodeSame(422);
        self::assertNull($this->reloadUser()->getLocale());
    }

    public function testPasswordChangeNeedsTheCurrentPassword(): void
    {
        $this->client->loginUser($this->user);
        $this->client->request('GET', '/admin/account');

        $this->client->submitForm('Change the password', [
            'change_password[current]' => 'not the password',
            'change_password[password][first]' => self::NEW_PASSWORD,
            'change_password[password][second]' => self::NEW_PASSWORD,
        ]);

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('.c-field__errors', 'The current password is wrong.');
        self::assertTrue($this->passwordIs(self::PASSWORD));
    }

    public function testPasswordIsChangedAndTheSessionStaysOpen(): void
    {
        $this->client->loginUser($this->user);
        $this->client->request('GET', '/admin/account');

        $this->client->submitForm('Change the password', [
            'change_password[current]' => self::PASSWORD,
            'change_password[password][first]' => self::NEW_PASSWORD,
            'change_password[password][second]' => self::NEW_PASSWORD,
        ]);

        self::assertResponseRedirects('/admin/account', 303);
        $this->client->followRedirect();
        self::assertResponseIsSuccessful();
        self::assertTrue($this->passwordIs(self::NEW_PASSWORD));
    }

    public function testPasswordChangeClosesTheOtherSessions(): void
    {
        // Another browser, logged in before the change
        $this->client->loginUser($this->user);
        $otherSession = $this->client->getCookieJar()->all();
        $this->client->getCookieJar()->clear();

        $this->client->loginUser($this->user);
        $this->client->request('GET', '/admin/account');
        $this->client->submitForm('Change the password', [
            'change_password[current]' => self::PASSWORD,
            'change_password[password][first]' => self::NEW_PASSWORD,
            'change_password[password][second]' => self::NEW_PASSWORD,
        ]);
        self::assertResponseRedirects('/admin/account', 303);

        $this->client->getCookieJar()->clear();
        foreach ($otherSession as $cookie) {
            $this->client->getCookieJar()->set($cookie);
        }
        $this->client->request('GET', '/admin/account');
        self::assertResponseRedirects('/admin/login');
    }

    public function testWeakPasswordIsRefused(): void
    {
        $this->client->loginUser($this->user);
        $this->client->request('GET', '/admin/account');

        $this->client->submitForm('Change the password', [
            'change_password[current]' => self::PASSWORD,
            'change_password[password][first]' => 'short',
            'change_password[password][second]' => 'short',
        ]);

        self::assertResponseStatusCodeSame(422);
        self::assertTrue($this->passwordIs(self::PASSWORD));
    }

    private function passwordIs(string $password): bool
    {
        $hasher = self::getContainer()->get(UserPasswordHasherInterface::class);
        self::assertInstanceOf(UserPasswordHasherInterface::class, $hasher);

        return $hasher->isPasswordValid($this->reloadUser(), $password);
    }

    private function reloadUser(): User
    {
        $this->entityManager()->clear();
        $user = $this->entityManager()->find(User::class, $this->user->getId());
        self::assertInstanceOf(User::class, $user);

        return $user;
    }

    private function entityManager(): EntityManagerInterface
    {
        $entityManager = self::getContainer()->get(EntityManagerInterface::class);
        self::assertInstanceOf(EntityManagerInterface::class, $entityManager);

        return $entityManager;
    }
}

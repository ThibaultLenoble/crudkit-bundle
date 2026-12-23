<?php

declare(strict_types=1);

namespace Tlenoble\CoreBundle\Tests\Functional\User;

use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\Mime\Email;
use Tlenoble\CoreBundle\Entity\User\AbstractUser;
use Tlenoble\CoreBundle\Tests\App\Entity\User;
use Tlenoble\CoreBundle\User\UserManager;

final class PasswordResetTest extends WebTestCase
{
    private const string OLD_PASSWORD = 'correct horse battery staple 42';
    private const string NEW_PASSWORD = 'another long passphrase 2027!';

    private KernelBrowser $client;

    /** @var list<Email> e-mails sent by the last link request */
    private array $sent = [];

    protected function setUp(): void
    {
        $this->client = self::createClient();
    }

    public function testLoginPageLinksToTheResetForm(): void
    {
        $this->client->request('GET', '/admin/login');

        self::assertSelectorExists('a[href="/admin/password/forgot"]');
    }

    public function testKnownAndUnknownAddressesGetTheSameAnswer(): void
    {
        $this->user('known@example.com');

        $known = $this->requestLink('known@example.com');
        self::assertCount(1, $this->sent);
        $unknown = $this->requestLink('nobody@example.com');
        self::assertCount(0, $this->sent);

        self::assertSame($known, $unknown);
    }

    public function testEmailIsBrandedWithItsStylesInlined(): void
    {
        $this->user('brand@example.com', 'fr');
        $this->requestLink('brand@example.com');

        $email = end($this->sent);
        self::assertInstanceOf(Email::class, $email);
        $html = (string) $email->getHtmlBody();
        $crawler = new Crawler($html);

        // Mail clients drop <style>: the button carries its colours itself
        $button = $crawler->filter('a.button');
        self::assertCount(1, $button);
        self::assertStringContainsString('background: #4f46e5', (string) $button->attr('style'));
        self::assertMatchesRegularExpression('#^http://localhost/admin/password/reset/[A-Za-z0-9_-]{43}$#', (string) $button->attr('href'));
        self::assertStringContainsString('border-radius: 16px', (string) $crawler->filter('td.card')->attr('style'));
        // In the language of the user, layout included
        self::assertSame('fr', $crawler->filter('html')->attr('lang'));
        self::assertStringContainsString('Vous recevez cet e-mail de', $crawler->filter('td.footer')->text());
        // The plain text part still holds the link
        self::assertStringContainsString((string) $button->attr('href'), (string) $email->getTextBody());
    }

    public function testFullResetFlow(): void
    {
        $this->user('reset@example.com');
        $this->requestLink('reset@example.com');
        $link = $this->linkFromEmail();

        // The token leaves the URL at the first visit
        $this->client->request('GET', $link);
        self::assertResponseRedirects('/admin/password/reset');
        $this->client->followRedirect();
        $this->client->submitForm('Change the password', [
            'reset_password[password][first]' => self::NEW_PASSWORD,
            'reset_password[password][second]' => self::NEW_PASSWORD,
        ]);
        self::assertResponseRedirects('/admin/login', 303);

        self::assertFalse($this->logIn('reset@example.com', self::OLD_PASSWORD));
        self::assertTrue($this->logIn('reset@example.com', self::NEW_PASSWORD));
    }

    public function testLinkWorksOnlyOnce(): void
    {
        $this->user('once@example.com');
        $this->requestLink('once@example.com');
        $link = $this->linkFromEmail();
        $this->resetThrough($link, self::NEW_PASSWORD);

        $this->client->request('GET', $link);
        $this->client->followRedirect();

        self::assertResponseStatusCodeSame(400);
        self::assertSelectorTextContains('[role=alert]', 'invalid or has expired');
    }

    public function testOnlyTheLastLinkWorks(): void
    {
        $this->user('twice@example.com');
        $this->requestLink('twice@example.com');
        $first = $this->linkFromEmail();
        $this->requestLink('twice@example.com');

        $this->client->request('GET', $first);
        $this->client->followRedirect();

        self::assertResponseStatusCodeSame(400);
    }

    public function testExpiredLinkIsRefused(): void
    {
        $user = $this->user('late@example.com');
        $this->requestLink('late@example.com');
        $link = $this->linkFromEmail();
        $stored = $this->entityManager()->find(User::class, $user->getId());
        self::assertInstanceOf(User::class, $stored);
        $reflection = new \ReflectionProperty(AbstractUser::class, 'passwordResetExpiresAt');
        $reflection->setValue($stored, new \DateTimeImmutable('-1 second'));
        $this->entityManager()->flush();

        $this->client->request('GET', $link);
        $this->client->followRedirect();

        self::assertResponseStatusCodeSame(400);
    }

    public function testWeakNewPasswordIsRefused(): void
    {
        $this->user('weak@example.com');
        $this->requestLink('weak@example.com');
        $this->client->request('GET', $this->linkFromEmail());
        $this->client->followRedirect();

        $this->client->submitForm('Change the password', [
            'reset_password[password][first]' => 'password',
            'reset_password[password][second]' => 'password',
        ]);

        self::assertResponseStatusCodeSame(422);
        self::assertTrue($this->logIn('weak@example.com', self::OLD_PASSWORD));
    }

    public function testDisabledAccountGetsNoLink(): void
    {
        $this->user('off@example.com')->setEnabled(false);
        $this->entityManager()->flush();

        $this->requestLink('off@example.com');

        self::assertCount(0, $this->sent);
    }

    public function testRequestsForOneAddressAreLimited(): void
    {
        $this->client->disableReboot();
        $this->user('flood@example.com');

        $sent = 0;
        for ($i = 0; $i < 5; ++$i) {
            $this->requestLink('flood@example.com');
            $sent += \count($this->sent);
        }

        self::assertSame(3, $sent);
    }

    public function testMalformedTokenIsNotFound(): void
    {
        $this->client->request('GET', '/admin/password/reset/short');

        self::assertResponseStatusCodeSame(404);
    }

    public function testEmailIsSentInTheLanguageOfTheUser(): void
    {
        $this->user('fr@example.com', 'fr');

        $this->requestLink('fr@example.com');

        self::assertCount(1, $this->sent);
        self::assertSame('Réinitialisez votre mot de passe', $this->sent[0]->getSubject());
    }

    /**
     * @return array{int, string} status and message of the answer
     */
    private function requestLink(string $email): array
    {
        $this->client->request('GET', '/admin/password/forgot');
        // The message logger is not reset between requests: keep only what this one sent
        $before = \count(self::getMailerMessages());
        $this->client->submitForm('Send the link', ['forgot_password[email]' => $email]);
        $status = $this->client->getResponse()->getStatusCode();
        $this->sent = array_values(array_filter(\array_slice(self::getMailerMessages(), $before), static fn (object $message): bool => $message instanceof Email));
        $this->client->followRedirect();

        return [$status, $this->client->getCrawler()->filter('[role=status]')->text()];
    }

    private function linkFromEmail(): string
    {
        $email = end($this->sent);
        self::assertInstanceOf(Email::class, $email);
        self::assertSame(1, preg_match('#http://localhost(/admin/password/reset/[A-Za-z0-9_-]{43})#', (string) $email->getTextBody(), $match));

        return $match[1];
    }

    private function resetThrough(string $link, string $password): void
    {
        $this->client->request('GET', $link);
        $this->client->followRedirect();
        $this->client->submitForm('Change the password', [
            'reset_password[password][first]' => $password,
            'reset_password[password][second]' => $password,
        ]);
    }

    private function logIn(string $email, string $password): bool
    {
        // A new browser session for each attempt
        $this->client->getCookieJar()->clear();
        $this->client->request('GET', '/admin/login');
        $this->client->submitForm('Log in', ['_username' => $email, '_password' => $password]);

        return $this->client->getResponse()->isRedirect('http://localhost/admin/');
    }

    private function user(string $email, ?string $locale = null): User
    {
        $manager = self::getContainer()->get(UserManager::class);
        self::assertInstanceOf(UserManager::class, $manager);
        $user = $manager->create($email, self::OLD_PASSWORD, ['ROLE_ADMIN'], $locale);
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

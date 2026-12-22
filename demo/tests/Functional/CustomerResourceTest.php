<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use App\Entity\User;

/**
 * Access rules of the "customer" resource: refused ones first, then the allowed ones.
 */
final class CustomerResourceTest extends WebTestCase
{
    private KernelBrowser $client;

    protected function setUp(): void
    {
        $this->client = self::createClient();
    }

    public function testAnonymousVisitorIsSentToTheLogin(): void
    {
        $this->client->request('GET', $this->url('index'));

        self::assertResponseRedirects();
        self::assertStringEndsWith('/login', (string) $this->client->getResponse()->headers->get('Location'));
    }

    public function testUserWithoutTheRoleIsRefused(): void
    {
        $this->logIn(['ROLE_USER']);

        $this->client->request('GET', $this->url('index'));
        self::assertResponseStatusCodeSame(403);

        $this->client->request('GET', $this->url('new'));
        self::assertResponseStatusCodeSame(403);
    }

    public function testAdminSeesTheList(): void
    {
        $this->logIn(['ROLE_ADMIN']);

        $this->client->request('GET', $this->url('index'));

        self::assertResponseIsSuccessful();
    }

    public function testFormWithoutCsrfTokenIsRefused(): void
    {
        $this->logIn(['ROLE_ADMIN']);

        $this->client->request('POST', $this->url('new'), ['customer' => ['_token' => 'forged']]);

        self::assertResponseStatusCodeSame(422);
    }

    public function testAdminCreatesAnItem(): void
    {
        $this->logIn(['ROLE_ADMIN']);
        $this->client->request('GET', $this->url('new'));

        $this->client->submitForm('Save', [
            'customer[identity][firstName]' => 'Sample First name',
            'customer[identity][lastName]' => 'Sample Last name',
            'customer[identity][email]' => 'sample@example.com',
            'customer[preferences][birthDate]' => '2026-01-15',
        ]);

        self::assertResponseStatusCodeSame(303);
    }

    /**
     * @param list<string> $roles
     */
    private function logIn(array $roles): void
    {
        $user = new User()->setEmail(bin2hex(random_bytes(6)) . '@example.com')->setRoles($roles)->setPassword('not-used');
        $entityManager = self::getContainer()->get(EntityManagerInterface::class);
        self::assertInstanceOf(EntityManagerInterface::class, $entityManager);
        $entityManager->persist($user);
        $entityManager->flush();

        $this->client->loginUser($user);
    }

    private function url(string $action): string
    {
        return self::getContainer()->get('router')->generate('core_customer_' . $action);
    }
}

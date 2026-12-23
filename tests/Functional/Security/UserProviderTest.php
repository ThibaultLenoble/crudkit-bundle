<?php

declare(strict_types=1);

namespace CrudKit\Bundle\Tests\Functional\Security;

use CrudKit\Bundle\Security\User\UserProvider;
use CrudKit\Bundle\Tests\App\Entity\User;
use CrudKit\Bundle\Tests\Functional\TestHelpers;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Security\Core\Exception\UnsupportedUserException;
use Symfony\Component\Security\Core\User\InMemoryUser;

final class UserProviderTest extends WebTestCase
{
    use TestHelpers;

    public function testTheSessionOfADeletedUserEnds(): void
    {
        $client = self::createClient();
        $user = $this->account(['ROLE_ADMIN']);
        $client->loginUser($user);
        $client->request('GET', '/admin/');
        self::assertResponseIsSuccessful();

        $this->entityManager()->remove($this->entityManager()->find(User::class, $user->getId()) ?? $user);
        $this->entityManager()->flush();
        $client->request('GET', '/admin/');

        self::assertResponseRedirects('/admin/login');
    }

    public function testAUserOfAnotherProviderIsNotRefreshed(): void
    {
        self::bootKernel();

        $this->expectException(UnsupportedUserException::class);
        $this->provider()->refreshUser(new InMemoryUser('someone', null));
    }

    public function testARehashedPasswordIsSaved(): void
    {
        self::bootKernel();
        $user = $this->account(['ROLE_ADMIN']);

        $this->provider()->upgradePassword($user, 'new-hash');
        $this->entityManager()->clear();

        self::assertSame('new-hash', $this->entityManager()->find(User::class, $user->getId())?->getPassword());
    }

    private function provider(): UserProvider
    {
        $provider = self::getContainer()->get(UserProvider::class);
        self::assertInstanceOf(UserProvider::class, $provider);

        return $provider;
    }
}

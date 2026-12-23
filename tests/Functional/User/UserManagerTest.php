<?php

declare(strict_types=1);

namespace Tlenoble\CoreBundle\Tests\Functional\User;

use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Tlenoble\CoreBundle\Security\User\UserProvider;
use Tlenoble\CoreBundle\Tests\App\Entity\User;
use Tlenoble\CoreBundle\User\InvalidUserException;
use Tlenoble\CoreBundle\User\UserManager;

final class UserManagerTest extends KernelTestCase
{
    private const string STRONG_PASSWORD = 'correct horse battery staple 42';

    public function testCreatedUserIsStoredWithAHashedPassword(): void
    {
        $user = $this->manager()->create('  Alice@Example.COM ', self::STRONG_PASSWORD, ['ROLE_ADMIN']);
        $this->entityManager()->clear();

        $stored = $this->entityManager()->find(User::class, $user->getId());
        self::assertInstanceOf(User::class, $stored);
        self::assertSame('alice@example.com', $stored->getEmail());
        self::assertSame(['ROLE_ADMIN', 'ROLE_USER'], $stored->getRoles());
        self::assertNotSame(self::STRONG_PASSWORD, $stored->getPassword());
        self::assertTrue($this->hasher()->isPasswordValid($stored, self::STRONG_PASSWORD));
    }

    public function testEmailIsUniqueWhateverItsCase(): void
    {
        $this->manager()->create('bob@example.com', self::STRONG_PASSWORD);

        $this->expectException(InvalidUserException::class);
        $this->expectExceptionMessage('email');

        $this->manager()->create('BOB@example.com', self::STRONG_PASSWORD);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function weakPasswords(): iterable
    {
        yield 'too short' => ['Sh0rt!pass'];
        yield 'long but predictable' => ['aaaaaaaaaaaaaaaa'];
        yield 'empty' => [''];
        yield 'too long (hashing DoS)' => [str_repeat('Ab1!', 1025)];
    }

    #[DataProvider('weakPasswords')]
    public function testWeakPasswordIsRefused(string $password): void
    {
        $this->expectException(InvalidUserException::class);

        $this->manager()->create('carol@example.com', $password);
    }

    public function testInvalidEmailIsRefused(): void
    {
        $this->expectException(InvalidUserException::class);

        $this->manager()->create('not-an-email', self::STRONG_PASSWORD);
    }

    public function testInvalidRoleIsRefused(): void
    {
        $this->expectException(InvalidUserException::class);

        $this->manager()->create('dave@example.com', self::STRONG_PASSWORD, ['admin']);
    }

    public function testProviderFindsTheUserWhateverTheCaseTyped(): void
    {
        $this->manager()->create('erin@example.com', self::STRONG_PASSWORD);

        $provider = self::getContainer()->get(UserProvider::class);
        self::assertInstanceOf(UserProvider::class, $provider);

        self::assertSame('erin@example.com', $provider->loadUserByIdentifier(' ERIN@example.com')->getUserIdentifier());
    }

    private function manager(): UserManager
    {
        $manager = self::getContainer()->get(UserManager::class);
        self::assertInstanceOf(UserManager::class, $manager);

        return $manager;
    }

    private function entityManager(): EntityManagerInterface
    {
        $entityManager = self::getContainer()->get(EntityManagerInterface::class);
        self::assertInstanceOf(EntityManagerInterface::class, $entityManager);

        return $entityManager;
    }

    private function hasher(): UserPasswordHasherInterface
    {
        $hasher = self::getContainer()->get(UserPasswordHasherInterface::class);
        self::assertInstanceOf(UserPasswordHasherInterface::class, $hasher);

        return $hasher;
    }
}

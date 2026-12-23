<?php

declare(strict_types=1);

namespace CrudKit\Bundle\Tests\Functional;

use CrudKit\Bundle\Tests\App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Helpers of the functional tests (KernelTestCase and WebTestCase).
 */
trait TestHelpers
{
    protected function entityManager(): EntityManagerInterface
    {
        $entityManager = self::getContainer()->get(EntityManagerInterface::class);
        self::assertInstanceOf(EntityManagerInterface::class, $entityManager);

        return $entityManager;
    }

    /**
     * A saved user with these roles, logged in through the session only (no usable password).
     *
     * @param list<string> $roles
     */
    protected function account(array $roles, ?string $email = null): User
    {
        $user = new User()->setEmail($email ?? bin2hex(random_bytes(5)) . '@example.com')->setRoles($roles)->setPassword('not-used');
        $this->entityManager()->persist($user);
        $this->entityManager()->flush();

        return $user;
    }
}

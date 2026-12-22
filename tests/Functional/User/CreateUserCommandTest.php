<?php

declare(strict_types=1);

namespace Tlenoble\CoreBundle\Tests\Functional\User;

use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;
use Tlenoble\CoreBundle\Tests\App\Entity\User;

final class CreateUserCommandTest extends KernelTestCase
{
    public function testCreatesAUserWithTheHiddenPassword(): void
    {
        $tester = $this->tester();
        $tester->setInputs(['correct horse battery staple 42']);

        $tester->execute(['email' => 'admin@example.com', '--role' => ['ROLE_ADMIN']]);

        $tester->assertCommandIsSuccessful();
        $user = $this->entityManager()->getRepository(User::class)->findOneBy(['email' => 'admin@example.com']);
        self::assertInstanceOf(User::class, $user);
        self::assertContains('ROLE_ADMIN', $user->getRoles());
    }

    public function testWeakPasswordFailsWithoutCreatingTheUser(): void
    {
        $tester = $this->tester();
        $tester->setInputs(['password']);

        self::assertSame(Command::FAILURE, $tester->execute(['email' => 'weak@example.com']));
        self::assertNull($this->entityManager()->getRepository(User::class)->findOneBy(['email' => 'weak@example.com']));
    }

    public function testInvalidRoleIsRefusedBeforeAskingThePassword(): void
    {
        self::assertSame(Command::INVALID, $this->tester()->execute(['email' => 'x@example.com', '--role' => ['admin']]));
    }

    private function tester(): CommandTester
    {
        $application = new Application(self::bootKernel());

        return new CommandTester($application->find('core:user:create'));
    }

    private function entityManager(): EntityManagerInterface
    {
        $entityManager = self::getContainer()->get(EntityManagerInterface::class);
        self::assertInstanceOf(EntityManagerInterface::class, $entityManager);

        return $entityManager;
    }
}

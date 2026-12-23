<?php

declare(strict_types=1);

namespace CrudKit\Bundle\Tests\Functional\User;

use CrudKit\Bundle\Tests\App\Entity\User;
use CrudKit\Bundle\Tests\Functional\TestHelpers;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;

final class CreateUserCommandTest extends KernelTestCase
{
    use TestHelpers;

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

    public function testEmptyPasswordIsRefused(): void
    {
        $tester = $this->tester();
        $tester->setInputs(['']);

        self::assertSame(Command::INVALID, $tester->execute(['email' => 'empty@example.com']));
        self::assertNull($this->entityManager()->getRepository(User::class)->findOneBy(['email' => 'empty@example.com']));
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
}

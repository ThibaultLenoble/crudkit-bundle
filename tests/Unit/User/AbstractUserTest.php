<?php

declare(strict_types=1);

namespace Tlenoble\CoreBundle\Tests\Unit\User;

use PHPUnit\Framework\TestCase;
use Symfony\Component\Security\Core\Exception\CustomUserMessageAccountStatusException;
use Symfony\Component\Uid\UuidV7;
use Tlenoble\CoreBundle\Security\User\UserChecker;
use Tlenoble\CoreBundle\Tests\App\Entity\User;

final class AbstractUserTest extends TestCase
{
    public function testSessionCopyHoldsNoPasswordHash(): void
    {
        $user = $this->user();

        self::assertStringNotContainsString('$2y$13$hash', serialize($user));
    }

    public function testUnchangedUserStaysLoggedIn(): void
    {
        $user = $this->user();

        self::assertTrue($user->isEqualTo($this->sessionCopy($user)));
        self::assertTrue($this->sessionCopy($user)->isEqualTo($user));
    }

    public function testPasswordChangeEndsTheSessions(): void
    {
        $user = $this->user();
        $session = $this->sessionCopy($user);

        $user->setPassword('$2y$13$other');

        self::assertFalse($user->isEqualTo($session));
        self::assertFalse($session->isEqualTo($user));
    }

    public function testDisablingEndsTheSessions(): void
    {
        $user = $this->user();
        $session = $this->sessionCopy($user);

        $user->setEnabled(false);

        self::assertFalse($user->isEqualTo($session));
    }

    public function testRoleChangeEndsTheSessions(): void
    {
        $user = $this->user();
        $session = $this->sessionCopy($user);

        $user->setRoles(['ROLE_ADMIN']);

        self::assertFalse($user->isEqualTo($session));
    }

    public function testDisabledUserCannotLogIn(): void
    {
        $this->expectException(CustomUserMessageAccountStatusException::class);

        new UserChecker()->checkPreAuth($this->user()->setEnabled(false));
    }

    public function testIdentifiersAreNotSequential(): void
    {
        self::assertInstanceOf(UuidV7::class, $this->user()->getId());
        self::assertNotSame($this->user()->getId()->toRfc4122(), $this->user()->getId()->toRfc4122());
    }

    private function user(): User
    {
        return new User()->setEmail('user@example.com')->setPassword('$2y$13$hash');
    }

    private function sessionCopy(User $user): User
    {
        // phpcs:ignore Generic.PHP.ForbiddenFunctions.Found -- reproduces the session storage, with a class whitelist
        $copy = unserialize(serialize($user), ['allowed_classes' => [User::class, UuidV7::class, \DateTimeImmutable::class]]);
        self::assertInstanceOf(User::class, $copy);

        return $copy;
    }
}

<?php

declare(strict_types=1);

namespace CrudKit\Bundle\Tests\App\User;

use CrudKit\Bundle\Entity\User\AbstractUser;
use CrudKit\Bundle\User\ImpersonationPolicyInterface;
use Symfony\Component\DependencyInjection\Attribute\AsAlias;
use Symfony\Component\DependencyInjection\Attribute\When;

/**
 * An application that asks for the consent of the user: a code, here the start of their address.
 */
#[When('test_headless')]
#[AsAlias(ImpersonationPolicyInterface::class)]
final class ConsentPolicy implements ImpersonationPolicyInterface
{
    public function needsCode(): bool
    {
        return true;
    }

    public function allows(AbstractUser $actor, AbstractUser $target, #[\SensitiveParameter] string $code): bool
    {
        return '' !== $code && hash_equals(substr($target->getEmail(), 0, 6), $code);
    }
}

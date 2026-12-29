<?php

declare(strict_types=1);

namespace CrudKit\Bundle\User;

use CrudKit\Bundle\Entity\User\AbstractUser;
use Symfony\Component\DependencyInjection\Attribute\AsAlias;

/**
 * Default policy: the rules of the core are enough.
 */
#[AsAlias(ImpersonationPolicyInterface::class)]
final class AllowImpersonation implements ImpersonationPolicyInterface
{
    public function needsCode(): bool
    {
        return false;
    }

    public function allows(AbstractUser $actor, AbstractUser $target, #[\SensitiveParameter] string $code): bool
    {
        return true;
    }
}

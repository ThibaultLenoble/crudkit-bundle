<?php

declare(strict_types=1);

namespace CrudKit\Bundle\User;

use CrudKit\Bundle\Entity\User\AbstractUser;

/**
 * Last word on an impersonation, once the rules of the core are met: a policy can refuse one,
 * never allow what they refuse. Replace it to ask for the consent of the user, for instance with
 * a code they give: #[AsAlias(ImpersonationPolicyInterface::class)] on a service of the application.
 */
interface ImpersonationPolicyInterface
{
    /**
     * Whether a code is asked in the back-office.
     */
    public function needsCode(): bool;

    /**
     * Called once per attempt, which is rate limited: a code used once can be forgotten here.
     */
    public function allows(AbstractUser $actor, AbstractUser $target, #[\SensitiveParameter] string $code): bool;
}

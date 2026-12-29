<?php

declare(strict_types=1);

namespace CrudKit\Bundle\Validator\User;

use Symfony\Component\Validator\Constraint;

/**
 * One account per address. UniqueEntity compares columns, which an encrypted address does not allow.
 */
#[\Attribute(\Attribute::TARGET_CLASS)]
final class UniqueEmail extends Constraint
{
    public string $message = 'core.user.email.taken';

    public function getTargets(): string
    {
        return self::CLASS_CONSTRAINT;
    }
}

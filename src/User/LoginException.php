<?php

declare(strict_types=1);

namespace CrudKit\Bundle\User;

/**
 * Why a login through the API was refused.
 */
final class LoginException extends \RuntimeException
{
    /** Unknown account, disabled account, wrong password, wrong code: never told apart */
    public const string INVALID = 'invalid';
    /** The password is right: the account needs a code too */
    public const string CODE_REQUIRED = 'code_required';
    public const string THROTTLED = 'throttled';

    public function __construct(
        public readonly string $reason,
    ) {
        parent::__construct('Login refused: ' . $reason);
    }
}

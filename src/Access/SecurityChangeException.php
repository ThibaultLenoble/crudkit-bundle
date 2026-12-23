<?php

declare(strict_types=1);

namespace CrudKit\Bundle\Access;

/**
 * A change refused by a safeguard. The message is a translation key of the CrudKit domain.
 */
final class SecurityChangeException extends \RuntimeException
{
}

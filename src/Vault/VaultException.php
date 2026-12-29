<?php

declare(strict_types=1);

namespace CrudKit\Bundle\Vault;

/**
 * A refused change of a vault, with the field at fault and a translation key (domain CrudKit).
 */
final class VaultException extends \RuntimeException
{
    public function __construct(
        public readonly string $field,
        string $message,
    ) {
        parent::__construct($message);
    }
}

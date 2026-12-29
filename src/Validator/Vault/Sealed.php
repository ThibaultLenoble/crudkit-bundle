<?php

declare(strict_types=1);

namespace CrudKit\Bundle\Validator\Vault;

use Symfony\Component\Validator\Constraint;

/**
 * A property only its author, and the people they allow, can read (crud_kit.vault):
 *
 *     #[Sealed]
 *     #[ORM\Column(type: Types::TEXT, nullable: true)]
 *     private ?string $note = null;
 *
 * Its form field is SealedType. The validation refuses any text in clear. Read at compile time
 * too: such a property cannot be searched, sorted nor filtered, and the activity log never copies it.
 */
#[\Attribute(\Attribute::TARGET_PROPERTY)]
final class Sealed extends Constraint
{
    public string $message = 'core.vault.in_clear';
}

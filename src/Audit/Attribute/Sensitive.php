<?php

declare(strict_types=1);

namespace CrudKit\Bundle\Audit\Attribute;

/**
 * The activity log records that this property changed, never its values: passwords, secrets,
 * tokens, personal data that must not be copied.
 *
 *     #[Sensitive]
 *     #[ORM\Column]
 *     private string $iban;
 *
 * Read at compile time.
 */
#[\Attribute(\Attribute::TARGET_PROPERTY)]
final readonly class Sensitive
{
}

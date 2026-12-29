<?php

declare(strict_types=1);

namespace CrudKit\Bundle\Resource\Attribute;

/**
 * The person an item belongs to: an association to one user, set by the core when the item is
 * created.
 *
 *     #[Owner]
 *     #[ORM\ManyToOne]
 *     #[ORM\JoinColumn(nullable: false)]
 *     private ?User $owner = null;
 *
 * Only they see the item, wherever the core reads one (lists, counts, pages, API, choices of a
 * form), whatever the roles: a super admin sees their own items only. Whoever they let read their
 * vault reads the item too, without changing it. See ItemOwnership.
 *
 * Read at compile time only.
 */
#[\Attribute(\Attribute::TARGET_PROPERTY)]
final readonly class Owner
{
}

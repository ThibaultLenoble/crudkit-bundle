<?php

declare(strict_types=1);

namespace Tlenoble\CoreBundle\Resource\Attribute;

/**
 * The lists of the entity may be sorted by this property (give it a database index).
 * On a to-one association, "path" names the field of the target to sort by:
 *
 *     #[Sortable(path: 'name')]
 *     private Category $category;     // sorts by category.name
 *
 * "default" makes it the sort of the list when the request asks for none.
 * Read at compile time only.
 */
#[\Attribute(\Attribute::TARGET_PROPERTY)]
final readonly class Sortable
{
    /**
     * @param 'asc'|'desc'|null $default
     */
    public function __construct(
        public ?string $path = null,
        public ?string $default = null,
    ) {
        if (null !== $default && !\in_array($default, ['asc', 'desc'], true)) {
            throw new \InvalidArgumentException(\sprintf('Invalid default sort direction "%s": "asc" or "desc".', $default));
        }
    }
}

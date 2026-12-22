<?php

declare(strict_types=1);

namespace Tlenoble\CoreBundle\Resource\Attribute;

/**
 * The lists of the entity can be filtered on this property. The type of filter follows from
 * the property: boolean, date or date-time (range), number (range), backed enum (choice),
 * to-one association (choice of items), text (contains). "type" picks another one, an
 * application type included (#[AsFilterType]).
 *
 *     #[Filter]
 *     private bool $active;
 *
 *     #[ORM\ManyToOne]
 *     #[Filter(path: 'name')]        // the items are found by their name as one types
 *                                    // (autocomplete: false for a plain list)
 *     private Category $category;
 *
 * Read at compile time only.
 */
#[\Attribute(\Attribute::TARGET_PROPERTY)]
final readonly class Filter
{
    /**
     * @param string|null $type         name of a filter type; inferred when null
     * @param string|null $label        translation key or text; the field label when null
     * @param string|null $path         on an association: the text field of the target that names its items
     * @param bool        $autocomplete on an association with a path: its items are searched as one types
     */
    public function __construct(
        public ?string $type = null,
        public ?string $label = null,
        public ?string $path = null,
        public bool $autocomplete = true,
    ) {
    }
}

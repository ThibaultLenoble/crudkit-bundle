<?php

declare(strict_types=1);

namespace Tlenoble\CoreBundle\Resource\Attribute;

/**
 * The items of this to-one association can be searched by their label: in the filter of the
 * list and in the AutocompleteType field of the form, through one endpoint. A #[Filter] with a
 * path on an association declares it too, unless it says autocomplete: false.
 *
 *     #[ORM\ManyToOne]
 *     #[Autocomplete(label: 'name')]
 *     private Category $category;
 *
 * The endpoint answers whoever may list, create or edit the resource, with the identifier and
 * the label of at most 20 items. Read at compile time only.
 */
#[\Attribute(\Attribute::TARGET_PROPERTY)]
final readonly class Autocomplete
{
    /**
     * @param string $label text field of the target that names and finds its items
     */
    public function __construct(
        public string $label,
    ) {
    }
}

<?php

declare(strict_types=1);

namespace CrudKit\Bundle\Resource\Attribute;

use CrudKit\Bundle\Resource\SearchMode;

/**
 * The search box of the lists looks in this text property. On a to-one association, "path"
 * names the text field of the target; repeat the attribute to search several of them:
 *
 *     #[Searchable(path: 'name')]
 *     private Category $category;     // searches category.name
 *
 * Read at compile time only.
 */
#[\Attribute(\Attribute::TARGET_PROPERTY | \Attribute::IS_REPEATABLE)]
final readonly class Searchable
{
    public function __construct(
        public ?string $path = null,
        public SearchMode $mode = SearchMode::Contains,
    ) {
    }
}

<?php

declare(strict_types=1);

namespace CrudKit\Bundle\Resource\Bulk;

use CrudKit\Bundle\Resource\Action;

/**
 * Offers a BulkActionInterface service in the list of a resource:
 *
 *     #[AsBulkAction(resource: 'product', name: 'feature', label: 'product.bulk.feature')]
 *     final class FeatureProducts implements BulkActionInterface { ... }
 *
 * requires: the action each item must be granted (edit by default). label is a translation key
 * of translationDomain. Read at compile time.
 */
#[\Attribute(\Attribute::TARGET_CLASS | \Attribute::IS_REPEATABLE)]
final readonly class AsBulkAction
{
    public function __construct(
        public string $resource,
        public string $name,
        public string $label,
        public Action $requires = Action::Edit,
        public string $translationDomain = 'resources',
    ) {
    }
}

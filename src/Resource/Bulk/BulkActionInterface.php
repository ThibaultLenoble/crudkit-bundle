<?php

declare(strict_types=1);

namespace CrudKit\Bundle\Resource\Bulk;

use CrudKit\Bundle\Resource\ResourceDefinition;

/**
 * An action of the application on many items of a resource, offered in its list. Declared with
 * #[AsBulkAction]. The core checks the CSRF token, the right on each item and the confirmation
 * first, and flushes afterwards: execute() only changes the items.
 */
interface BulkActionInterface
{
    public const string TAG = 'crud_kit.bulk_action';

    /**
     * @param list<object> $items every one granted the action the attribute requires
     */
    public function execute(ResourceDefinition $definition, array $items): void;
}

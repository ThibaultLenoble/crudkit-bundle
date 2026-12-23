<?php

declare(strict_types=1);

namespace CrudKit\Bundle\Tests\App\Bulk;

use CrudKit\Bundle\Resource\Bulk\AsBulkAction;
use CrudKit\Bundle\Resource\Bulk\BulkActionInterface;
use CrudKit\Bundle\Resource\ResourceDefinition;
use CrudKit\Bundle\Tests\App\Entity\Product;

/**
 * An application bulk action: features the checked products (a field outside the form).
 */
#[AsBulkAction(resource: 'product', name: 'feature', label: 'Feature')]
final class FeatureProducts implements BulkActionInterface
{
    public function execute(ResourceDefinition $definition, array $items): void
    {
        foreach ($items as $item) {
            if ($item instanceof Product) {
                $item->setFeatured(true);
            }
        }
    }
}

<?php

declare(strict_types=1);

namespace CrudKit\Bundle\Tests\Unit\Resource\Filter\Fixture;

use CrudKit\Bundle\Resource\ResourceDefinition;
use CrudKit\Bundle\Resource\ResourceInterface;
use CrudKit\Bundle\Tests\App\Entity\Product;

/**
 * Asks to show first a filter it does not have.
 */
final class UnknownPrimaryFilterResource implements ResourceInterface
{
    public static function definition(): ResourceDefinition
    {
        return ResourceDefinition::create('unknown_primary', Product::class)->listField('name')->primaryFilters('price', 'colour');
    }
}

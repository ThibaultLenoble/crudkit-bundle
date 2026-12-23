<?php

declare(strict_types=1);

namespace CrudKit\Bundle\Tests\Unit\Resource\Filter\Fixture;

use CrudKit\Bundle\Resource\ResourceDefinition;
use CrudKit\Bundle\Resource\ResourceInterface;
use CrudKit\Bundle\Tests\App\Entity\Product;

/**
 * Filters by a type that only some tests declare.
 */
final class PostcodeResource implements ResourceInterface
{
    public static function definition(): ResourceDefinition
    {
        return ResourceDefinition::create('unchecked_thing', Product::class)->listField('name')->filter('name', 'postcode');
    }
}

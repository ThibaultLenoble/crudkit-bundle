<?php

declare(strict_types=1);

namespace Tlenoble\CoreBundle\Tests\Unit\Resource\Filter\Fixture;

use Tlenoble\CoreBundle\Resource\ResourceDefinition;
use Tlenoble\CoreBundle\Resource\ResourceInterface;
use Tlenoble\CoreBundle\Tests\App\Entity\Product;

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

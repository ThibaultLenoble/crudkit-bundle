<?php

declare(strict_types=1);

namespace Tlenoble\CoreBundle\Tests\App\Resource;

use Tlenoble\CoreBundle\Resource\Action;
use Tlenoble\CoreBundle\Resource\ResourceDefinition;
use Tlenoble\CoreBundle\Resource\ResourceInterface;
use Tlenoble\CoreBundle\Tests\App\Entity\Product;
use Tlenoble\CoreBundle\Tests\App\Form\ProductType;

final class ProductResource implements ResourceInterface
{
    public static function definition(): ResourceDefinition
    {
        return ResourceDefinition::create('product', Product::class)
            ->form(ProductType::class)
            ->listField('name', sortable: true)
            ->listField('price', sortable: true)
            ->listField('active')
            ->listField('category.name')
            ->search('name', 'category.name')
            ->sortBy('name')
            ->perPage(10)
            ->api()
            ->role(Action::Delete, 'ROLE_SUPER_ADMIN');
    }
}

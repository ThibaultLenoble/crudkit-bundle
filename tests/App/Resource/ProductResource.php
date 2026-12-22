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
            // Sort and search: #[Sortable] and #[Searchable] on the entity
            ->listField('name')
            ->listField('price')
            ->listField('active')
            ->listField('category.name')
            ->perPage(10)
            ->api()
            // After an edit, back to the list (creation keeps the default: the detail)
            ->redirectAfter(edit: Action::Index)
            ->role(Action::Delete, 'ROLE_SUPER_ADMIN');
    }
}

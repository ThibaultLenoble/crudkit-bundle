<?php

declare(strict_types=1);

namespace App\Resource;

use App\Entity\Product;
use App\Form\ProductType;
use Tlenoble\CoreBundle\Resource\Action;
use Tlenoble\CoreBundle\Resource\ResourceDefinition;
use Tlenoble\CoreBundle\Resource\ResourceInterface;

final class ProductResource implements ResourceInterface
{
    public static function definition(): ResourceDefinition
    {
        return ResourceDefinition::create('product', Product::class)
            ->form(ProductType::class)
            ->listField('name')
            ->listField('price')
            ->listField('stock')
            ->listField('active')
            ->listField('category.name')
            ->showField('name')
            ->showField('description')
            ->showField('price')
            ->showField('stock')
            ->showField('active')
            ->showField('category.name')
            ->api()
            // After an edit, back to the list as it was left; after a creation, the detail (default)
            ->redirectAfter(edit: Action::Index)
            ->menu('catalog', order: 10, icon: 'box');
    }
}

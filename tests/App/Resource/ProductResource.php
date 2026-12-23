<?php

declare(strict_types=1);

namespace CrudKit\Bundle\Tests\App\Resource;

use CrudKit\Bundle\Resource\Action;
use CrudKit\Bundle\Resource\ResourceDefinition;
use CrudKit\Bundle\Resource\ResourceInterface;
use CrudKit\Bundle\Tests\App\Entity\Product;
use CrudKit\Bundle\Tests\App\Form\ProductType;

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
            // Changed on many products at once from the list
            ->bulkEdit('active', 'category')
            // Shown in the row of filters; "active" waits behind "more" until it is used
            ->primaryFilters('category', 'price')
            ->role(Action::Delete, 'ROLE_SUPER_ADMIN')
            // Adds a button beside the edit and delete ones
            ->template(Action::Show, 'product/show.html.twig');
    }
}

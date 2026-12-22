<?php

declare(strict_types=1);

namespace App\Resource;

use App\Entity\Category;
use App\Form\CategoryType;
use Tlenoble\CoreBundle\Resource\ResourceDefinition;
use Tlenoble\CoreBundle\Resource\ResourceInterface;

final class CategoryResource implements ResourceInterface
{
    public static function definition(): ResourceDefinition
    {
        return ResourceDefinition::create('category', Category::class)
            ->form(CategoryType::class)
            ->listField('name', sortable: true)
            ->showField('name')
            ->showField('description')
            ->search('name')
            ->sortBy('name')
            ->menu('catalog', order: 20, icon: 'tag');
    }
}

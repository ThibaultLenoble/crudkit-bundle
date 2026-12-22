<?php

declare(strict_types=1);

namespace Tlenoble\CoreBundle\Tests\App\Resource;

use Tlenoble\CoreBundle\Resource\Action;
use Tlenoble\CoreBundle\Resource\ResourceDefinition;
use Tlenoble\CoreBundle\Resource\ResourceInterface;
use Tlenoble\CoreBundle\Tests\App\Entity\Category;

/**
 * Read only, and open to ROLE_EDITOR (below ROLE_ADMIN in the hierarchy of the tests kernel).
 */
final class CategoryResource implements ResourceInterface
{
    public static function definition(): ResourceDefinition
    {
        return ResourceDefinition::create('category', Category::class, 'ROLE_EDITOR')
            ->actions(Action::Index, Action::Show)
            ->listField('name', sortable: true)
            ->sortBy('name')
            ->menu('catalog', order: 10, icon: 'folder');
    }
}

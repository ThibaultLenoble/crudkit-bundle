<?php

declare(strict_types=1);

namespace CrudKit\Bundle\Tests\App\Resource;

use CrudKit\Bundle\Resource\Action;
use CrudKit\Bundle\Resource\ResourceDefinition;
use CrudKit\Bundle\Resource\ResourceInterface;
use CrudKit\Bundle\Tests\App\Entity\Category;

/**
 * Read only, and open to ROLE_EDITOR (below ROLE_ADMIN in the hierarchy of the tests kernel).
 */
final class CategoryResource implements ResourceInterface
{
    public static function definition(): ResourceDefinition
    {
        return ResourceDefinition::create('category', Category::class, 'ROLE_EDITOR')
            ->actions(Action::Index, Action::Show)
            ->listField('name')
            ->menu('catalog', order: 10, icon: 'folder')
            // Written too often to keep a trace of: out of the activity log
            ->audit(false);
    }
}

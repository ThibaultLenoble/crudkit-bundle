<?php

declare(strict_types=1);

namespace CrudKit\Bundle\Tests\Unit\Resource\Fixture;

use CrudKit\Bundle\Resource\Action;
use CrudKit\Bundle\Resource\ResourceDefinition;
use CrudKit\Bundle\Resource\ResourceInterface;
use CrudKit\Bundle\Tests\App\Entity\Category;

/**
 * Creates items, then sends to an edit form it does not have.
 */
final class RedirectToMissingPageResource implements ResourceInterface
{
    public static function definition(): ResourceDefinition
    {
        return ResourceDefinition::create('misdirected', Category::class)
            ->actions(Action::Index, Action::New)
            ->listField('name')
            ->redirectAfter(new: Action::Edit);
    }
}

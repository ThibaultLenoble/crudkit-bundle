<?php

declare(strict_types=1);

namespace CrudKit\Bundle\Tests\Unit\Resource\Fixture;

use CrudKit\Bundle\Resource\Action;
use CrudKit\Bundle\Resource\ResourceDefinition;
use CrudKit\Bundle\Resource\ResourceInterface;
use CrudKit\Bundle\Tests\App\Entity\Category;

/**
 * Bulk edit of a property the entity does not have ("missing"), without the edit action
 * ("no_edit"), or a list and a detail only ("plain").
 */
final class BulkEditResource implements ResourceInterface
{
    public static string $case = 'missing';

    public static function definition(): ResourceDefinition
    {
        $definition = ResourceDefinition::create('bulky', Category::class)->listField('name');

        return match (self::$case) {
            'missing' => $definition->bulkEdit('colour'),
            'no_edit' => $definition->actions(Action::Index, Action::Show)->bulkEdit('name'),
            default => $definition->actions(Action::Index, Action::Show),
        };
    }
}

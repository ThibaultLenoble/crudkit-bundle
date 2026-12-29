<?php

declare(strict_types=1);

namespace CrudKit\Bundle\Tests\Unit\Resource\Fixture;

use CrudKit\Bundle\Resource\Action;
use CrudKit\Bundle\Resource\ResourceDefinition;
use CrudKit\Bundle\Resource\ResourceInterface;
use CrudKit\Bundle\Tests\App\Entity\Note;
use CrudKit\Bundle\Tests\App\Entity\User;

final class EncryptedResource implements ResourceInterface
{
    public static string $case = 'show';

    public static function definition(): ResourceDefinition
    {
        $definition = ResourceDefinition::create('people', User::class)->actions(Action::Index);

        if ('bulk' === self::$case) {
            return ResourceDefinition::create('notes', Note::class)->listField('title')->bulkEdit('content');
        }

        return match (self::$case) {
            'search' => $definition->listField('firstName')->search('firstName'),
            'sort' => $definition->listField('firstName', sortable: true),
            default => $definition->listField('firstName'),
        };
    }
}

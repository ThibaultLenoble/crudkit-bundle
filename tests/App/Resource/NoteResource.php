<?php

declare(strict_types=1);

namespace CrudKit\Bundle\Tests\App\Resource;

use CrudKit\Bundle\Resource\ResourceDefinition;
use CrudKit\Bundle\Resource\ResourceInterface;
use CrudKit\Bundle\Tests\App\Entity\Note;
use CrudKit\Bundle\Tests\App\Form\NoteType;

/**
 * With a sealed field (crud_kit.vault), and a role of its own.
 */
final class NoteResource implements ResourceInterface
{
    public static function definition(): ResourceDefinition
    {
        return ResourceDefinition::create('note', Note::class, 'ROLE_NOTES')
            ->form(NoteType::class)
            ->listField('title')
            ->listField('content')
            ->showField('title')
            ->showField('content')
            ->api();
    }
}

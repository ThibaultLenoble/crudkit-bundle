<?php

declare(strict_types=1);

namespace CrudKit\Bundle\Tests\App\Resource;

use CrudKit\Bundle\Resource\ResourceDefinition;
use CrudKit\Bundle\Resource\ResourceInterface;
use CrudKit\Bundle\Tests\App\Entity\Document;
use CrudKit\Bundle\Tests\App\Form\DocumentType;

/**
 * Each person has their own (#[Owner]).
 */
final class DocumentResource implements ResourceInterface
{
    public static function definition(): ResourceDefinition
    {
        return ResourceDefinition::create('document', Document::class, 'ROLE_NOTES')
            ->form(DocumentType::class)
            ->listField('title')
            ->listField('folder.title')
            ->bulkEdit('title')
            ->menu(visible: false)
            ->api();
    }
}

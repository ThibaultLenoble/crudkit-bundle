<?php

declare(strict_types=1);

namespace Tlenoble\CoreBundle\Resource;

/**
 * Subject of the "core.resource.*" security attributes: the resource, and the item for the
 * actions that have one (show, edit, delete).
 */
final readonly class ResourceSubject
{
    public function __construct(
        public ResourceDefinition $definition,
        public ?object $item = null,
    ) {
    }
}

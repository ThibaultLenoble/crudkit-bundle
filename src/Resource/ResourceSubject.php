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
        public bool $anyItem = false,
    ) {
    }

    /**
     * "Could the user do this item action at all?", for menus and the API document. The real
     * call is still checked against its item.
     */
    public static function anyItem(ResourceDefinition $definition): self
    {
        return new self($definition, anyItem: true);
    }

    public function hasItem(): bool
    {
        return null !== $this->item || $this->anyItem;
    }
}

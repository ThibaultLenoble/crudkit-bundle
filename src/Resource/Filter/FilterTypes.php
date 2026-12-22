<?php

declare(strict_types=1);

namespace Tlenoble\CoreBundle\Resource\Filter;

use Psr\Container\ContainerInterface;
use Symfony\Component\DependencyInjection\Attribute\AutowireLocator;

/**
 * The filter types by name, loaded only when a list uses them.
 */
class FilterTypes
{
    public function __construct(
        #[AutowireLocator(FilterTypeInterface::TAG, indexAttribute: 'name')]
        private readonly ContainerInterface $types,
    ) {
    }

    public function get(string $name): FilterTypeInterface
    {
        $type = $this->types->has($name) ? $this->types->get($name) : null;
        if (!$type instanceof FilterTypeInterface) {
            throw new \LogicException(\sprintf('Unknown filter type "%s".', $name));
        }

        return $type;
    }
}

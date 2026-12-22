<?php

declare(strict_types=1);

namespace Tlenoble\CoreBundle\Resource\Filter;

/**
 * Registers a FilterTypeInterface service under a name, used by #[Filter(type: 'name')]:
 *
 *     #[AsFilterType('postcode')]
 *     final class PostcodeFilter implements FilterTypeInterface { ... }
 */
#[\Attribute(\Attribute::TARGET_CLASS)]
final readonly class AsFilterType
{
    public function __construct(
        public string $name,
    ) {
    }
}

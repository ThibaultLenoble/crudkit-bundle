<?php

declare(strict_types=1);

namespace Tlenoble\CoreBundle\Menu;

final readonly class MenuGroup
{
    /**
     * @param list<array{item: MenuItem, label: string, url: string, current: bool}> $entries
     */
    public function __construct(
        public string $name,
        public string $label,
        public array $entries,
    ) {
    }
}

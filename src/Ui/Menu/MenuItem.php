<?php

declare(strict_types=1);

namespace Tlenoble\CoreBundle\Ui\Menu;

/**
 * One entry of the admin menu. Shown only when the user is granted $permission (with $subject),
 * or always when no permission is set.
 */
final readonly class MenuItem
{
    /**
     * @param array<string, scalar> $routeParameters
     */
    public function __construct(
        public string $label,
        public string $route,
        public array $routeParameters = [],
        public string $group = 'content',
        public int $order = 0,
        public ?string $icon = null,
        public ?string $permission = null,
        public mixed $subject = null,
        public string $translationDomain = 'resources',
        /** Routes whose name starts with this also mark the entry as current */
        public ?string $activeRoutePrefix = null,
    ) {
    }
}

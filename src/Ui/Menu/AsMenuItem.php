<?php

declare(strict_types=1);

namespace Tlenoble\CoreBundle\Ui\Menu;

/**
 * Adds the routed controller action it is put on to the admin menu:
 *
 *     #[Route('/reports', name: 'app_reports')]
 *     #[AsMenuItem(label: 'menu.reports', group: 'analytics', icon: 'list', permission: 'ROLE_ADMIN')]
 *     public function reports(): Response
 *
 * Read when the container is compiled, never on a request.
 */
#[\Attribute(\Attribute::TARGET_METHOD)]
final readonly class AsMenuItem
{
    public function __construct(
        public string $label,
        public string $group = 'content',
        public int $order = 0,
        public ?string $icon = null,
        /** Security attribute (a role or a voter attribute) needed to see the entry */
        public ?string $permission = null,
        public string $translationDomain = 'resources',
        /** Routes starting with this keep the entry active; default: the name prefix of the controller #[Route] */
        public ?string $activeRoutePrefix = null,
    ) {
    }
}

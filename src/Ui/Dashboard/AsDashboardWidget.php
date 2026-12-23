<?php

declare(strict_types=1);

namespace CrudKit\Bundle\Ui\Dashboard;

/**
 * A tile of the dashboard, on a service implementing DashboardWidgetInterface. Read at compile time.
 *
 *     #[AsDashboardWidget(template: '@CrudKit/dashboard/stat.html.twig', order: 10)]
 *     final class ActiveProducts implements DashboardWidgetInterface
 *     {
 *         public function __construct(private DashboardData $data) {}
 *
 *         public function context(): ?array
 *         {
 *             return $this->data->stat('product', new TranslatableMessage('Active products'), ['active' => '1']);
 *         }
 *     }
 */
#[\Attribute(\Attribute::TARGET_CLASS)]
final readonly class AsDashboardWidget
{
    public function __construct(
        /** Twig template of the tile content, rendered with the variables of context() */
        public string $template,
        /** Smallest first */
        public int $order = 0,
        /** Two columns wide (from tablet width) */
        public bool $wide = false,
        /** Security attribute (a role or a voter attribute) needed to see the tile */
        public ?string $permission = null,
    ) {
    }
}

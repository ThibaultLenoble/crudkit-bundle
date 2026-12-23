<?php

declare(strict_types=1);

namespace App\Dashboard;

use CrudKit\Bundle\Ui\Dashboard\AsDashboardWidget;
use CrudKit\Bundle\Ui\Dashboard\DashboardData;
use CrudKit\Bundle\Ui\Dashboard\DashboardWidgetInterface;
use Symfony\Component\Translation\TranslatableMessage;

#[AsDashboardWidget(template: '@CrudKit/dashboard/stat.html.twig', order: 10)]
final readonly class ActiveProducts implements DashboardWidgetInterface
{
    public function __construct(private DashboardData $data)
    {
    }

    public function context(): ?array
    {
        // The filter of the product list: the tile links to the active products
        return $this->data->stat('product', new TranslatableMessage('dashboard.active_products', domain: 'resources'), ['active' => '1']);
    }
}

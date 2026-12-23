<?php

declare(strict_types=1);

namespace App\Dashboard;

use CrudKit\Bundle\Ui\Dashboard\AsDashboardWidget;
use CrudKit\Bundle\Ui\Dashboard\DashboardData;
use CrudKit\Bundle\Ui\Dashboard\DashboardWidgetInterface;
use Symfony\Component\Translation\TranslatableMessage;

#[AsDashboardWidget(template: '@CrudKit/dashboard/latest.html.twig', order: 30, wide: true)]
final class LowStock implements DashboardWidgetInterface
{
    public function __construct(private readonly DashboardData $data)
    {
    }

    public function context(): ?array
    {
        // Active products with the smallest stock first, the stock beside each name
        return $this->data->latest('product', new TranslatableMessage('dashboard.low_stock', domain: 'resources'), 5, sort: 'stock', direction: 'asc', filters: ['active' => '1'], detail: 'stock');
    }
}

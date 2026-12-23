<?php

declare(strict_types=1);

namespace CrudKit\Bundle\Tests\App\Dashboard;

use CrudKit\Bundle\Ui\Dashboard\AsDashboardWidget;
use CrudKit\Bundle\Ui\Dashboard\DashboardData;
use CrudKit\Bundle\Ui\Dashboard\DashboardWidgetInterface;

#[AsDashboardWidget(template: '@CrudKit/dashboard/latest.html.twig', order: 30, wide: true)]
final readonly class CheapestProducts implements DashboardWidgetInterface
{
    public function __construct(private DashboardData $data)
    {
    }

    public function context(): ?array
    {
        return $this->data->latest('product', 'Cheapest', 3, sort: 'price', direction: 'asc', detail: 'price');
    }
}

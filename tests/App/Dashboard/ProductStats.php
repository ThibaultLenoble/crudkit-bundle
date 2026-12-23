<?php

declare(strict_types=1);

namespace CrudKit\Bundle\Tests\App\Dashboard;

use CrudKit\Bundle\Ui\Dashboard\AsDashboardWidget;
use CrudKit\Bundle\Ui\Dashboard\DashboardData;
use CrudKit\Bundle\Ui\Dashboard\DashboardWidgetInterface;

#[AsDashboardWidget(template: '@CrudKit/dashboard/stat.html.twig', order: 20)]
final class ProductStats implements DashboardWidgetInterface
{
    public function __construct(private readonly DashboardData $data)
    {
    }

    public function context(): ?array
    {
        return $this->data->stat('product', 'Active products', ['active' => '1']);
    }
}

<?php

declare(strict_types=1);

namespace App\Dashboard;

use CrudKit\Bundle\Ui\Dashboard\AsDashboardWidget;
use CrudKit\Bundle\Ui\Dashboard\DashboardData;
use CrudKit\Bundle\Ui\Dashboard\DashboardWidgetInterface;
use Symfony\Component\Translation\TranslatableMessage;

#[AsDashboardWidget(template: '@CrudKit/dashboard/stat.html.twig', order: 20)]
final class Customers implements DashboardWidgetInterface
{
    public function __construct(private readonly DashboardData $data)
    {
    }

    public function context(): ?array
    {
        return $this->data->stat('customer', new TranslatableMessage('dashboard.customers', domain: 'resources'));
    }
}

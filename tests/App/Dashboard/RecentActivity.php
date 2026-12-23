<?php

declare(strict_types=1);

namespace CrudKit\Bundle\Tests\App\Dashboard;

use CrudKit\Bundle\Ui\Dashboard\AsDashboardWidget;
use CrudKit\Bundle\Ui\Dashboard\DashboardData;
use CrudKit\Bundle\Ui\Dashboard\DashboardWidgetInterface;

/**
 * On the activity log, which only super admins may list: no permission in the attribute.
 */
#[AsDashboardWidget(template: '@CrudKit/dashboard/latest.html.twig', order: 40)]
final readonly class RecentActivity implements DashboardWidgetInterface
{
    public function __construct(private DashboardData $data)
    {
    }

    public function context(): ?array
    {
        return $this->data->latest('audit_log', 'Recent activity', 3, title: 'entityLabel', detail: 'action');
    }
}

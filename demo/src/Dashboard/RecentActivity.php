<?php

declare(strict_types=1);

namespace App\Dashboard;

use CrudKit\Bundle\Ui\Dashboard\AsDashboardWidget;
use CrudKit\Bundle\Ui\Dashboard\DashboardData;
use CrudKit\Bundle\Ui\Dashboard\DashboardWidgetInterface;
use Symfony\Component\Translation\TranslatableMessage;

/**
 * Who did what, newest first. Hidden from who may not read the activity log: DashboardData
 * checks its voter.
 */
#[AsDashboardWidget(template: '@CrudKit/dashboard/latest.html.twig', order: 40, wide: true)]
final class RecentActivity implements DashboardWidgetInterface
{
    public function __construct(private readonly DashboardData $data)
    {
    }

    public function context(): ?array
    {
        return $this->data->latest('audit_log', new TranslatableMessage('dashboard.recent_activity', domain: 'resources'), 6, title: 'actor', detail: 'action');
    }
}

<?php

declare(strict_types=1);

namespace CrudKit\Bundle\Tests\App\Dashboard;

use CrudKit\Bundle\Ui\Dashboard\AsDashboardWidget;
use CrudKit\Bundle\Ui\Dashboard\DashboardWidgetInterface;

/**
 * First by its order, for super admins only, and hidden when there is nothing to say.
 */
#[AsDashboardWidget(template: '@CrudKit/dashboard/stat.html.twig', order: 10, permission: 'ROLE_SUPER_ADMIN')]
final class AdminNote implements DashboardWidgetInterface
{
    public static bool $silent = false;

    public function context(): ?array
    {
        return self::$silent ? null : ['label' => 'Pending reviews', 'value' => 7, 'url' => null, 'icon' => 'alert'];
    }
}

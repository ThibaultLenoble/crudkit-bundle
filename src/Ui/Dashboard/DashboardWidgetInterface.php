<?php

declare(strict_types=1);

namespace CrudKit\Bundle\Ui\Dashboard;

interface DashboardWidgetInterface
{
    /**
     * Variables of the template, or null to hide the tile (no data, or no right to see it).
     * Called for the dashboard page only: keep it to one query.
     *
     * @return array<string, mixed>|null
     */
    public function context(): ?array;
}

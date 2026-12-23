<?php

declare(strict_types=1);

namespace CrudKit\Bundle\Tests\App\Menu;

use CrudKit\Bundle\Ui\Menu\MenuItem;
use CrudKit\Bundle\Ui\Menu\MenuProviderInterface;

final class HelpMenuProvider implements MenuProviderInterface
{
    public function items(): iterable
    {
        yield new MenuItem('Help', 'test_page', group: 'analytics', order: 50, icon: 'info');
    }
}

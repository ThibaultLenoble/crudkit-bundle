<?php

declare(strict_types=1);

namespace Tlenoble\CoreBundle\Tests\App\Menu;

use Tlenoble\CoreBundle\Ui\Menu\MenuItem;
use Tlenoble\CoreBundle\Ui\Menu\MenuProviderInterface;

final class HelpMenuProvider implements MenuProviderInterface
{
    public function items(): iterable
    {
        yield new MenuItem('Help', 'test_page', group: 'analytics', order: 50, icon: 'info');
    }
}

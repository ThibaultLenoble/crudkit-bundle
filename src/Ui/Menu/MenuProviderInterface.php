<?php

declare(strict_types=1);

namespace Tlenoble\CoreBundle\Ui\Menu;

use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;

/**
 * Entries that depend on data (one per saved report, per tenant...). Static entries are better
 * declared with #[AsMenuItem]. Called once per request that renders the menu.
 */
#[AutoconfigureTag(self::TAG)]
interface MenuProviderInterface
{
    public const string TAG = 'tlenoble_core.menu_provider';

    /**
     * @return iterable<MenuItem>
     */
    public function items(): iterable;
}

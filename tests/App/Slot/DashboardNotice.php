<?php

declare(strict_types=1);

namespace Tlenoble\CoreBundle\Tests\App\Slot;

use Tlenoble\CoreBundle\Resource\ResourceDefinition;
use Tlenoble\CoreBundle\Ui\Slot\AsSlotContent;
use Tlenoble\CoreBundle\Ui\Slot\SlotContentInterface;

#[AsSlotContent('dashboard.top', template: 'slot/notice.html.twig', priority: 10)]
#[AsSlotContent('crud.index.toolbar', template: 'slot/toolbar.html.twig')]
final class DashboardNotice implements SlotContentInterface
{
    public function context(string $slot, array $context): ?array
    {
        if ('crud.index.toolbar' === $slot) {
            // Only on the product list
            $definition = $context['definition'] ?? null;

            return $definition instanceof ResourceDefinition && 'product' === $definition->getName() ? ['label' => 'Export'] : null;
        }

        return ['message' => '<b>Maintenance</b> tonight'];
    }
}

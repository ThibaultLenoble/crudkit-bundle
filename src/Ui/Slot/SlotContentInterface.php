<?php

declare(strict_types=1);

namespace Tlenoble\CoreBundle\Ui\Slot;

/**
 * Decides, for each rendering, whether the content shows and with which variables.
 */
interface SlotContentInterface
{
    /**
     * @param array<string, mixed> $context variables given by the template to core_slot()
     *
     * @return array<string, mixed>|null variables for the template, or null to show nothing
     */
    public function context(string $slot, array $context): ?array;
}

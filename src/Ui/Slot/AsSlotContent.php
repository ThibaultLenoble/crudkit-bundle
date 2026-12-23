<?php

declare(strict_types=1);

namespace Tlenoble\CoreBundle\Ui\Slot;

/**
 * Renders a template in a named place of the back-office templates, without overriding them:
 *
 *     #[AsSlotContent('crud.index.toolbar', template: 'admin/_export_button.html.twig')]
 *     final class ExportButton implements SlotContentInterface { ... }
 *
 * Read when the container is compiled. Higher priority comes first.
 */
#[\Attribute(\Attribute::TARGET_CLASS | \Attribute::IS_REPEATABLE)]
final readonly class AsSlotContent
{
    public function __construct(
        public string $slot,
        public string $template,
        public int $priority = 0,
    ) {
    }
}

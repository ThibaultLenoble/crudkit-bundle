<?php

declare(strict_types=1);

namespace CrudKit\Bundle\Ui\Slot;

use Psr\Container\ContainerInterface;
use Twig\Attribute\AsTwigFunction;
use Twig\Environment;

/**
 * core_slot('crud.index.toolbar', {definition: definition}) in a template renders the contents
 * declared with #[AsSlotContent] for that slot. Contents are lazy: only those of the slots
 * actually rendered are built.
 */
final class SlotRenderer
{
    /**
     * @param array<string, list<array{service: string, template: string}>> $slots set by SlotPass, by priority
     */
    public function __construct(
        private readonly ContainerInterface $contents,
        private readonly array $slots = [],
    ) {
    }

    /**
     * @param array<string, mixed> $context
     */
    #[AsTwigFunction('core_slot', needsEnvironment: true, isSafe: ['html'])]
    public function render(Environment $twig, string $slot, array $context = []): string
    {
        $html = '';
        foreach ($this->slots[$slot] ?? [] as $content) {
            $service = $this->contents->get($content['service']);
            if (!$service instanceof SlotContentInterface) {
                continue;
            }
            $variables = $service->context($slot, $context);
            if (null !== $variables) {
                // Rendered by Twig with autoescaping on, like any template
                $html .= $twig->render($content['template'], [...$context, ...$variables, 'slot' => $slot]);
            }
        }

        return $html;
    }

    /**
     * @return list<string>
     */
    public function slots(): array
    {
        return array_keys($this->slots);
    }
}

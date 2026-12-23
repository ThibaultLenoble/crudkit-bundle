<?php

declare(strict_types=1);

namespace Tlenoble\CoreBundle\DependencyInjection\Ui;

use Symfony\Component\DependencyInjection\Compiler\CompilerPassInterface;
use Symfony\Component\DependencyInjection\Compiler\ServiceLocatorTagPass;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Reference;
use Tlenoble\CoreBundle\Ui\Slot\SlotContentInterface;
use Tlenoble\CoreBundle\Ui\Slot\SlotRenderer;

/**
 * Groups the #[AsSlotContent] services by slot and priority, behind a service locator.
 */
final class SlotPass implements CompilerPassInterface
{
    public const string TAG = 'tlenoble_core.slot_content';

    public function process(ContainerBuilder $container): void
    {
        if (!$container->hasDefinition(SlotRenderer::class)) {
            return;
        }

        $slots = [];
        $references = [];
        foreach ($container->findTaggedServiceIds(self::TAG) as $id => $tags) {
            $class = $container->getDefinition($id)->getClass();
            if (null === $class || !is_a($class, SlotContentInterface::class, true)) {
                throw new \LogicException(\sprintf('"%s" has #[AsSlotContent] but does not implement %s.', $id, SlotContentInterface::class));
            }
            foreach ($tags as $tag) {
                $slot = self::string($tag, 'slot');
                $template = self::string($tag, 'template');
                if (null !== $slot && null !== $template) {
                    $slots[$slot][] = ['service' => $id, 'template' => $template, 'priority' => self::int($tag, 'priority')];
                }
            }
            $references[$id] = new Reference($id);
        }

        foreach ($slots as $slot => $contents) {
            usort($contents, static fn (array $a, array $b): int => $b['priority'] <=> $a['priority']);
            $slots[$slot] = array_map(static fn (array $content): array => ['service' => $content['service'], 'template' => $content['template']], $contents);
        }

        $container->getDefinition(SlotRenderer::class)
            ->setArgument('$contents', ServiceLocatorTagPass::register($container, $references))
            ->setArgument('$slots', $slots);
    }

    /**
     * @param mixed $tag attributes of a tag, as autoconfiguration wrote them
     */
    private static function string(mixed $tag, string $key): ?string
    {
        $value = \is_array($tag) ? ($tag[$key] ?? null) : null;

        return \is_string($value) ? $value : null;
    }

    private static function int(mixed $tag, string $key): int
    {
        $value = \is_array($tag) ? ($tag[$key] ?? null) : null;

        return \is_int($value) ? $value : 0;
    }
}

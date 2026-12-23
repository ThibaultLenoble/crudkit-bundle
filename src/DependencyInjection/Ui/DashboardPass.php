<?php

declare(strict_types=1);

namespace CrudKit\Bundle\DependencyInjection\Ui;

use CrudKit\Bundle\Ui\Dashboard\DashboardRenderer;
use CrudKit\Bundle\Ui\Dashboard\DashboardWidgetInterface;
use Symfony\Component\DependencyInjection\Compiler\CompilerPassInterface;
use Symfony\Component\DependencyInjection\Compiler\ServiceLocatorTagPass;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Reference;

/**
 * Collects the #[AsDashboardWidget] services, in their order, for DashboardRenderer.
 */
final class DashboardPass implements CompilerPassInterface
{
    public const string TAG = 'crud_kit.dashboard_widget';

    public function process(ContainerBuilder $container): void
    {
        if (!$container->hasDefinition(DashboardRenderer::class)) {
            return;
        }

        $widgets = [];
        $references = [];
        foreach ($container->findTaggedServiceIds(self::TAG) as $id => $tags) {
            $class = $container->getDefinition($id)->getClass();
            if (null === $class || !is_a($class, DashboardWidgetInterface::class, true)) {
                throw new \LogicException(\sprintf('"%s" has #[AsDashboardWidget] but does not implement %s.', $id, DashboardWidgetInterface::class));
            }
            foreach ($tags as $tag) {
                $template = \is_array($tag) && \is_string($tag['template'] ?? null) ? $tag['template'] : '';
                if ('' === $template) {
                    throw new \LogicException(\sprintf('The #[AsDashboardWidget] of "%s" needs a template.', $id));
                }
                $permission = \is_array($tag) && \is_string($tag['permission'] ?? null) && '' !== $tag['permission'] ? $tag['permission'] : null;
                $widgets[] = [
                    'service' => $id,
                    'template' => $template,
                    'wide' => \is_array($tag) && true === ($tag['wide'] ?? false),
                    'permission' => $permission,
                    'order' => \is_array($tag) && \is_int($tag['order'] ?? null) ? $tag['order'] : 0,
                ];
            }
            $references[$id] = new Reference($id);
        }

        // Stable: equal orders keep the order of declaration
        usort($widgets, static fn (array $a, array $b): int => $a['order'] <=> $b['order']);

        $container->getDefinition(DashboardRenderer::class)
            ->setArgument('$services', ServiceLocatorTagPass::register($container, $references))
            ->setArgument('$widgets', array_map(static fn (array $widget): array => [
                'service' => $widget['service'],
                'template' => $widget['template'],
                'wide' => $widget['wide'],
                'permission' => $widget['permission'],
            ], $widgets));
    }
}

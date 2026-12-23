<?php

declare(strict_types=1);

namespace Tlenoble\CoreBundle\DependencyInjection\Ui;

use Symfony\Component\DependencyInjection\Compiler\CompilerPassInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Tlenoble\CoreBundle\Ui\Menu\MenuBuilder;

/**
 * Hands the entries tagged from #[AsMenuItem] to the menu builder, as plain arrays.
 */
final class MenuPass implements CompilerPassInterface
{
    public const string TAG = 'tlenoble_core.menu_item';

    public function process(ContainerBuilder $container): void
    {
        if (!$container->hasDefinition(MenuBuilder::class)) {
            return;
        }

        $items = [];
        foreach ($container->findTaggedServiceIds(self::TAG) as $tags) {
            foreach ($tags as $tag) {
                $label = self::string($tag, 'label');
                $route = self::string($tag, 'route');
                if (null === $label || null === $route) {
                    continue;
                }
                $items[] = [
                    'label' => $label,
                    'route' => $route,
                    'group' => self::string($tag, 'group') ?? 'content',
                    'order' => self::int($tag, 'order'),
                    'icon' => self::string($tag, 'icon'),
                    'permission' => self::string($tag, 'permission'),
                    'translationDomain' => self::string($tag, 'translationDomain') ?? 'resources',
                    'activeRoutePrefix' => self::string($tag, 'activeRoutePrefix'),
                ];
            }
        }

        $container->getDefinition(MenuBuilder::class)->setArgument('$items', $items);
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

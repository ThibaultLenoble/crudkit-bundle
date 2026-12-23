<?php

declare(strict_types=1);

namespace CrudKit\Bundle\DependencyInjection\Http;

use Symfony\Component\DependencyInjection\Compiler\CompilerPassInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;

/**
 * Keeps the controllers of the bundle out of the "routing.controllers" resource, which the
 * config/routes.yaml of a Symfony application imports. That import would replace their routes
 * from config/routes.php by routes without the prefix, outside the "^/admin" access rule.
 */
final class ControllerRoutePass implements CompilerPassInterface
{
    private const string TAG = 'routing.controller';

    public function process(ContainerBuilder $container): void
    {
        foreach (array_keys($container->findTaggedServiceIds(self::TAG)) as $id) {
            if (str_starts_with($id, 'CrudKit\\Bundle\\Controller\\')) {
                $container->getDefinition($id)->clearTag(self::TAG);
            }
        }
    }
}

<?php

declare(strict_types=1);

use Symfony\Component\Config\Definition\Configurator\DefinitionConfigurator;

return static function (DefinitionConfigurator $definition): void {
    $definition->rootNode()
        ->children()
            ->scalarNode('route_prefix')
                ->info('URL prefix of the back-office, e.g. "/admin".')
                ->defaultValue('/admin')
                ->cannotBeEmpty()
                ->validate()
                    // A path segment list only: no scheme, host, query, traversal or trailing slash
                    ->ifTrue(static fn (mixed $prefix): bool => !is_string($prefix) || 1 !== preg_match('#^(/[a-z0-9][a-z0-9_-]*)+$#', $prefix))
                    ->thenInvalid('The route prefix must look like "/admin" (lowercase segments, no trailing slash), %s given.')
                ->end()
            ->end()
        ->end();
};

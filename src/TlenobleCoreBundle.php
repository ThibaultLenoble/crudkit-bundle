<?php

declare(strict_types=1);

namespace Tlenoble\CoreBundle;

use Symfony\Component\Config\Definition\Configurator\DefinitionConfigurator;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\HttpKernel\Bundle\AbstractBundle;

final class TlenobleCoreBundle extends AbstractBundle
{
    #[\Override]
    protected string $extensionAlias = 'tlenoble_core';

    public function configure(DefinitionConfigurator $definition): void
    {
        $definition->import('../config/definition.php');
    }

    /**
     * @param array<mixed> $config processed by config/definition.php
     */
    public function loadExtension(array $config, ContainerConfigurator $container, ContainerBuilder $builder): void
    {
        $routePrefix = $config['route_prefix'] ?? null;
        if (!\is_string($routePrefix)) {
            throw new \LogicException('The "tlenoble_core.route_prefix" option must be a string.');
        }

        $container->parameters()->set('tlenoble_core.route_prefix', $routePrefix);
        $container->import('../config/services.php');
    }
}

<?php

declare(strict_types=1);

namespace Tlenoble\CoreBundle;

use Symfony\Component\Config\Definition\Configurator\DefinitionConfigurator;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\HttpKernel\Bundle\AbstractBundle;
use Tlenoble\CoreBundle\Security\Http\ContentSecurityPolicy;
use Tlenoble\CoreBundle\Security\Http\SecurityHeadersSubscriber;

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
        $container->import('../config/services.php');

        $container->parameters()->set('tlenoble_core.route_prefix', self::string($config, 'route_prefix'));

        $headers = self::array($config, 'security_headers');
        if (true !== ($headers['enabled'] ?? null)) {
            $container->services()->remove(SecurityHeadersSubscriber::class);
        } else {
            $container->services()->get(SecurityHeadersSubscriber::class)->arg('$hstsMaxAge', $headers['hsts_max_age'] ?? 0);
            $container->services()->get(ContentSecurityPolicy::class)->arg('$extraSources', $headers['csp'] ?? []);
        }
    }

    /**
     * @param array<mixed> $config
     */
    private static function string(array $config, string $key): string
    {
        $value = $config[$key] ?? null;
        if (!\is_string($value)) {
            throw new \LogicException(\sprintf('The "tlenoble_core.%s" option must be a string.', $key));
        }

        return $value;
    }

    /**
     * @param array<mixed> $config
     *
     * @return array<mixed>
     */
    private static function array(array $config, string $key): array
    {
        $value = $config[$key] ?? null;
        if (!\is_array($value)) {
            throw new \LogicException(\sprintf('The "tlenoble_core.%s" option must be an array.', $key));
        }

        return $value;
    }
}

<?php

declare(strict_types=1);

namespace Tlenoble\CoreBundle;

use Symfony\Component\Config\Definition\Configurator\DefinitionConfigurator;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\HttpKernel\Bundle\AbstractBundle;
use Tlenoble\CoreBundle\DependencyInjection\ResourcePass;
use Tlenoble\CoreBundle\Entity\AbstractUser;
use Tlenoble\CoreBundle\Resource\ResourceInterface;
use Tlenoble\CoreBundle\Security\Http\ContentSecurityPolicy;
use Tlenoble\CoreBundle\Security\Http\SecurityHeadersSubscriber;

final class TlenobleCoreBundle extends AbstractBundle
{
    #[\Override]
    protected string $extensionAlias = 'tlenoble_core';

    public function build(ContainerBuilder $container): void
    {
        $container->addCompilerPass(new ResourcePass());
    }

    public function configure(DefinitionConfigurator $definition): void
    {
        $definition->import('../config/definition.php');
    }

    /**
     * Doctrine mapping of the core entities and the password hasher of its users. Both are
     * plain defaults: the application configuration still wins.
     */
    public function prependExtension(ContainerConfigurator $container, ContainerBuilder $builder): void
    {
        $builder->prependExtensionConfig('doctrine', [
            'orm' => [
                'mappings' => [
                    'TlenobleCoreBundle' => [
                        'type' => 'attribute',
                        'is_bundle' => false,
                        'dir' => __DIR__ . '/Entity',
                        'prefix' => 'Tlenoble\\CoreBundle\\Entity',
                    ],
                ],
            ],
        ]);

        // "auto" picks the best available algorithm (bcrypt or sodium) and its cost evolves with Symfony
        $builder->prependExtensionConfig('security', [
            'password_hashers' => [AbstractUser::class => 'auto'],
        ]);
    }

    /**
     * @param array<mixed> $config processed by config/definition.php
     */
    public function loadExtension(array $config, ContainerConfigurator $container, ContainerBuilder $builder): void
    {
        $container->import('../config/services.php');
        $builder->registerForAutoconfiguration(ResourceInterface::class)->addTag(ResourcePass::TAG);

        $container->parameters()
            ->set('tlenoble_core.route_prefix', self::string($config, 'route_prefix'))
            ->set('tlenoble_core.user_class', self::string($config, 'user_class'));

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

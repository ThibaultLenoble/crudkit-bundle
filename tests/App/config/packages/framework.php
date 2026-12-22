<?php

declare(strict_types=1);

use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;

return static function (ContainerConfigurator $container): void {
    $container->extension('framework', [
        'secret' => 'tests-only-secret',
        'test' => true,
        'http_method_override' => false,
        'handle_all_throwables' => true,
        'session' => ['storage_factory_id' => 'session.storage.factory.mock_file'],
        'router' => ['utf8' => true],
        'php_errors' => ['log' => true],
    ]);

    $container->extension('twig', [
        'strict_variables' => true,
    ]);

    $container->extension('doctrine', [
        'dbal' => [
            'url' => '%env(resolve:DATABASE_URL)%',
            'dbname_suffix' => '_test',
        ],
        'orm' => [
            'mappings' => [],
        ],
    ]);

    $container->extension('security', [
        'providers' => ['in_memory' => ['memory' => null]],
        'firewalls' => ['main' => ['lazy' => true]],
    ]);
};

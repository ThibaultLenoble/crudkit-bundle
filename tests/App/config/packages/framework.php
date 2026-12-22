<?php

declare(strict_types=1);

use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Tlenoble\CoreBundle\Tests\App\Entity\User;
use Tlenoble\CoreBundle\User\UserChecker;
use Tlenoble\CoreBundle\User\UserProvider;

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
            'mappings' => [
                'App' => [
                    'type' => 'attribute',
                    'is_bundle' => false,
                    'dir' => dirname(__DIR__, 2) . '/Entity',
                    'prefix' => 'Tlenoble\\CoreBundle\\Tests\\App\\Entity',
                ],
            ],
        ],
    ]);

    $container->extension('tlenoble_core', [
        'user_class' => User::class,
    ]);

    // Each test runs in a transaction rolled back at its end: isolated and fast
    $container->extension('dama_doctrine_test', [
        'enable_static_connection' => true,
        'enable_static_meta_data_cache' => true,
        'enable_static_query_cache' => true,
    ]);

    $container->extension('security', [
        'providers' => ['core' => ['id' => UserProvider::class]],
        'firewalls' => ['main' => ['lazy' => true, 'provider' => 'core', 'user_checker' => UserChecker::class]],
    ]);
};

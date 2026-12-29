<?php

declare(strict_types=1);

use CrudKit\Bundle\Entity\User\AbstractUser;
use CrudKit\Bundle\Security\Api\ApiTokenHandler;
use CrudKit\Bundle\Security\User\UserChecker;
use CrudKit\Bundle\Security\User\UserProvider;
use CrudKit\Bundle\Tests\App\Entity\User;
use CrudKit\Bundle\Tests\App\HttpClient\LeakedPasswords;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;

return static function (ContainerConfigurator $container): void {
    // Login throttling state in memory: it lives as long as the kernel (one test), and is not
    // autoconfigured, so the reset between two requests of a test keeps it
    $container->services()
        ->set('test.login_throttling_cache', ArrayAdapter::class)
        ->autoconfigure(false);

    $container->extension('framework', [
        'secret' => 'tests-only-secret',
        'test' => true,
        'http_method_override' => false,
        'handle_all_throwables' => true,
        'session' => ['storage_factory_id' => 'session.storage.factory.mock_file'],
        'router' => ['utf8' => true, 'default_uri' => 'http://localhost'],
        'csrf_protection' => true,
        'mailer' => ['dsn' => 'null://null'],
        // No network: the breached password service answers from LeakedPasswords
        'http_client' => ['mock_response_factory' => LeakedPasswords::class],
        // Off by default under framework.test: on, to prove the refusal
        'validation' => ['not_compromised_password' => ['enabled' => true]],
        // Low enough for a test to reach it
        'rate_limiter' => ['crud_kit_autocomplete' => ['policy' => 'sliding_window', 'limit' => 15, 'interval' => '1 minute']],
        'default_locale' => 'en',
        'enabled_locales' => ['en', 'fr'],
        'translator' => ['fallbacks' => ['en']],
        'php_errors' => ['log' => true],
    ]);

    $container->extension('twig', [
        'strict_variables' => true,
    ]);

    $container->extension('doctrine', [
        'dbal' => [
            'url' => '%env(resolve:DATABASE_URL)%',
            'dbname_suffix' => '_test%env(default::TEST_TOKEN)%',
        ],
        'orm' => [
            'mappings' => [
                'App' => [
                    'type' => 'attribute',
                    'is_bundle' => false,
                    'dir' => dirname(__DIR__, 2) . '/Entity',
                    'prefix' => 'CrudKit\\Bundle\\Tests\\App\\Entity',
                ],
            ],
        ],
    ]);

    // The test_headless environment has no back-office: the API alone, under /api
    $headless = 'test_headless' === $container->env();
    // test_rotated: the same application, once its master key changed
    $rotated = 'test_rotated' === $container->env();
    $encryption = $rotated || 'test_encryption' === $container->env();
    // The User entity encrypts a column of its own, with or without crud_kit.encryption. A
    // tests-only master key: a real one is outside the application (docs/encryption.md)
    $container->extension('key_management', ['clients' => 'sodium://default?keys[app]=' . ($rotated ? 'dGVzdHMtb25seS1uZXctbWFzdGVyLWtleS0zMmJ5dCE' : 'dGVzdHMtb25seS1tYXN0ZXIta2V5LTMyLWJ5dGVzISE')]);
    $container->extension('crud_kit', [
        ...$encryption ? ['encryption' => ['index_key' => $rotated ? 'AZX976zAK4cA/AGjyc/nb5gF26+d54qfNuJa+j7MsUUTi4XHMuMKkLhDImx0rTXxdFE1lEmeqXpYreKcOBzFyhlqdrCriAMiBQ==' : 'AfFwDMWUkHmL+u1UBMwmPrTVjwpEB2T+HNs/AttS7vx65CeFYwbpPpiEcD0zGjfSqUB98VroI4ngY89jqhZ66MA+RusIg2gXyg==']] : [],
        'admin' => ['enabled' => !$headless],
        'user_class' => User::class,
        'password_reset' => ['from_email' => 'no-reply@example.com', 'url' => $headless ? 'https://app.example.com/reset?token={token}' : null],
        'api' => ['rate_limit' => 30, 'prefix' => $headless ? '/api' : null, 'admin' => $headless, 'auth' => ['enabled' => $headless, 'registration' => $headless]],
        'vault' => ['enabled' => 'test_no_menu_tiles' !== $container->env()],
        'impersonation' => ['enabled' => $headless || 'test_impersonation' === $container->env()],
        'two_factor' => ['issuer' => 'Core tests', 'require_password' => 'test_require_password' === $container->env()],
        // The test_no_menu_tiles environment checks the dashboard without the menu tiles
        'dashboard' => ['menu_tiles' => 'test_no_menu_tiles' !== $container->env()],
    ]);

    // Each test runs in a transaction rolled back at its end: isolated and fast
    // The static caches are shared by the environments, and this one has other column types
    $container->extension('dama_doctrine_test', [
        'enable_static_connection' => true,
        'enable_static_meta_data_cache' => !$encryption,
        'enable_static_query_cache' => !$encryption,
    ]);

    $container->extension('security', [
        // Cheap hashing in tests only
        'password_hashers' => [AbstractUser::class => ['algorithm' => 'auto', 'cost' => 4, 'time_cost' => 3, 'memory_cost' => 10]],
        'providers' => ['core' => ['id' => UserProvider::class]],
        'firewalls' => [
            'api' => [
                'pattern' => $headless ? '^/api/' : '^/admin/api/',
                'stateless' => true,
                'provider' => 'core',
                'user_checker' => UserChecker::class,
                'access_token' => ['token_handler' => ApiTokenHandler::class],
            ],
            ...$headless ? [] : [
                'main' => [
                    'lazy' => true,
                    'provider' => 'core',
                    'user_checker' => UserChecker::class,
                    'form_login' => [
                        'login_path' => 'core_login',
                        'check_path' => 'core_login',
                        'default_target_path' => 'core_home',
                        'enable_csrf' => true,
                        'username_parameter' => '_username',
                        'password_parameter' => '_password',
                    ],
                    'login_throttling' => ['max_attempts' => 5, 'interval' => '15 minutes', 'cache_pool' => 'test.login_throttling_cache'],
                    'logout' => ['path' => 'core_logout', 'target' => 'core_login', 'enable_csrf' => true],
                    'two_factor' => ['auth_form_path' => 'core_2fa_login', 'check_path' => 'core_2fa_check', 'enable_csrf' => true],
                ],
            ],
        ],
        'role_hierarchy' => [
            'ROLE_ADMIN' => ['ROLE_EDITOR'],
            'ROLE_SUPER_ADMIN' => ['ROLE_ADMIN'],
            // A role of the application above the super admin
            ...'test_impersonation' === $container->env() ? ['ROLE_OWNER' => ['ROLE_SUPER_ADMIN']] : [],
        ],
        // README: the way back stays open to an account that may not enter the back-office
        'access_control' => $headless ? [
            ['path' => '^/api/(login$|password/|account/register$)', 'roles' => 'PUBLIC_ACCESS'],
            ['path' => '^/api/', 'roles' => 'ROLE_USER'],
        ] : [
            ['path' => '^/admin/impersonation/exit$', 'roles' => 'IS_IMPERSONATOR'],
            ['path' => '^/admin/(login$|password/)', 'roles' => 'PUBLIC_ACCESS'],
            // Between the password and the code: only the two-factor form
            ['path' => '^/admin/2fa', 'roles' => 'IS_AUTHENTICATED_2FA_IN_PROGRESS'],
            ['path' => '^/admin/api/', 'roles' => 'ROLE_API'],
            ['path' => '^/admin', 'roles' => 'ROLE_ADMIN'],
        ],
    ]);
};

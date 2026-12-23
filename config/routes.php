<?php

declare(strict_types=1);

use Symfony\Component\Routing\Loader\Configurator\RoutingConfigurator;
use Tlenoble\CoreBundle\Controller\Resource\AutocompleteController;
use Tlenoble\CoreBundle\Controller\Ui\HomeController;
use Tlenoble\CoreBundle\Controller\User\PasswordResetController;
use Tlenoble\CoreBundle\Controller\User\SecurityController;
use Tlenoble\CoreBundle\Controller\User\TwoFactorController;
use Tlenoble\CoreBundle\Routing\Resource\ResourceRouteLoader;

/*
 * Import in the application: config/routes/tlenoble_core.yaml
 *     tlenoble_core:
 *         resource: '@TlenobleCoreBundle/config/routes.php'
 */
return static function (RoutingConfigurator $root): void {
    $routes = $root->collection()->prefix('%tlenoble_core.route_prefix%');

    // Items of a searchable association, for its filter and its form field
    $routes->add('core_autocomplete', '/autocomplete/{resource}/{property}')
        ->controller(AutocompleteController::class)
        ->requirements(['resource' => '[a-z][a-z0-9_]{0,63}', 'property' => '[A-Za-z][A-Za-z0-9_]{0,63}'])
        ->methods(['GET']);

    $routes->add('core_home', '/')
        ->controller(HomeController::class)
        ->methods(['GET']);

    $routes->add('core_login', '/login')
        ->controller([SecurityController::class, 'login'])
        ->methods(['GET', 'POST']);

    $routes->add('core_logout', '/logout')
        ->controller([SecurityController::class, 'logout'])
        ->methods(['GET']);

    // The controller answers 404 when tlenoble_core.password_reset is disabled
    $routes->add('core_password_forgot', '/password/forgot')
        ->controller([PasswordResetController::class, 'forgot'])
        ->methods(['GET', 'POST']);

    $routes->add('core_password_reset_token', '/password/reset/{token}')
        ->controller([PasswordResetController::class, 'token'])
        ->requirements(['token' => '[A-Za-z0-9_-]{43}'])
        ->methods(['GET']);

    $routes->add('core_password_reset', '/password/reset')
        ->controller([PasswordResetController::class, 'reset'])
        ->methods(['GET', 'POST']);

    // Two-factor step of the login (form rendered by SchebTwoFactorBundle, check done by the firewall)
    $routes->add('core_2fa_login', '/2fa')
        ->controller('scheb_two_factor.form_controller::form')
        ->methods(['GET']);

    $routes->add('core_2fa_check', '/2fa/check')
        ->methods(['POST']);

    $routes->add('core_account_two_factor', '/account/two-factor')
        ->controller([TwoFactorController::class, 'manage'])
        ->methods(['GET', 'POST']);

    $routes->add('core_account_two_factor_disable', '/account/two-factor/disable')
        ->controller([TwoFactorController::class, 'disable'])
        ->methods(['POST']);

    // Controllers routed by #[Route]
    foreach (['User/AccountController', 'Api/ApiDocController', 'Access/SecurityAdminController', 'Ui/ThemeController'] as $controller) {
        $root->import('../src/Controller/' . $controller . '.php', 'attribute')->prefix('%tlenoble_core.route_prefix%');
    }

    $root->import('.', ResourceRouteLoader::TYPE)->prefix('%tlenoble_core.route_prefix%');
};

<?php

declare(strict_types=1);

use Symfony\Component\Routing\Loader\Configurator\RoutingConfigurator;
use Tlenoble\CoreBundle\Controller\HomeController;
use Tlenoble\CoreBundle\Controller\PasswordResetController;
use Tlenoble\CoreBundle\Controller\SecurityController;
use Tlenoble\CoreBundle\Routing\ResourceRouteLoader;

/*
 * Import in the application: config/routes/tlenoble_core.yaml
 *     tlenoble_core:
 *         resource: '@TlenobleCoreBundle/config/routes.php'
 */
return static function (RoutingConfigurator $root): void {
    $routes = $root->collection()->prefix('%tlenoble_core.route_prefix%');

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

    $root->import('.', ResourceRouteLoader::TYPE)->prefix('%tlenoble_core.route_prefix%');
};

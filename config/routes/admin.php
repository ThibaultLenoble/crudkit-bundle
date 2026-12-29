<?php

declare(strict_types=1);

use CrudKit\Bundle\Controller\Resource\AutocompleteController;
use CrudKit\Bundle\Controller\Ui\HomeController;
use CrudKit\Bundle\Controller\User\PasswordResetController;
use CrudKit\Bundle\Controller\User\SecurityController;
use CrudKit\Bundle\Controller\User\TwoFactorController;
use Symfony\Component\Routing\Loader\Configurator\RoutingConfigurator;

/*
 * Pages of the back-office apart from the resources, imported by CoreRouteLoader under
 * crud_kit.route_prefix. Not imported at all when crud_kit.admin is disabled.
 */
return static function (RoutingConfigurator $routes): void {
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

    // The controller answers 404 when crud_kit.password_reset is disabled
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
        $routes->import('../../src/Controller/' . $controller . '.php', 'attribute');
    }
};

<?php

declare(strict_types=1);

use CrudKit\Bundle\Routing\CoreRouteLoader;
use Symfony\Component\Routing\Loader\Configurator\RoutingConfigurator;

/*
 * Import in the application: config/routes/crud_kit.yaml
 *     crud_kit:
 *         resource: '@CrudKitBundle/config/routes.php'
 *
 * The routes and their prefixes follow the crud_kit configuration: see CoreRouteLoader.
 */
return static function (RoutingConfigurator $routes): void {
    $routes->import('.', CoreRouteLoader::TYPE);
};

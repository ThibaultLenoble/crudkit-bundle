<?php

declare(strict_types=1);

namespace CrudKit\Bundle\Routing\Resource;

use CrudKit\Bundle\Controller\Api\ApiController;
use CrudKit\Bundle\Resource\Action;
use CrudKit\Bundle\Resource\ResourceRegistry;
use Symfony\Component\Config\Loader\Loader;
use Symfony\Component\Config\Resource\FileResource;
use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;
use Symfony\Component\Routing\Route;
use Symfony\Component\Routing\RouteCollection;

/**
 * Routes of every resource, imported under their prefix by CoreRouteLoader. Pages, for "product":
 * core_product_index GET /admin/product, core_product_new GET|POST /admin/product/new,
 * core_product_show GET /admin/product/{id}, core_product_edit GET|POST /admin/product/{id}/edit,
 * core_product_delete POST /admin/product/{id}/delete.
 */
#[AutoconfigureTag('routing.loader')]
final class ResourceRouteLoader extends Loader
{
    public const string TYPE = 'crud_kit_resources';
    public const string API_TYPE = 'crud_kit_api_resources';

    /**
     * Identifiers are UUIDs or integers: anything else never reaches the database.
     */
    public const string ID_REQUIREMENT = '[0-9a-fA-F]{8}-[0-9a-fA-F]{4}-[0-9a-fA-F]{4}-[0-9a-fA-F]{4}-[0-9a-fA-F]{12}|[1-9][0-9]{0,18}';

    private const array PATHS = [
        'index' => ['', ['GET']],
        'new' => ['/new', ['GET', 'POST']],
        'show' => ['/{id}', ['GET']],
        'edit' => ['/{id}/edit', ['GET', 'POST']],
        'delete' => ['/{id}/delete', ['POST']],
    ];

    /**
     * JSON API routes, for resources with ->api(): path suffix and method per action.
     */
    private const array API_PATHS = [
        'index' => ['', 'GET'],
        'new' => ['', 'POST'],
        'show' => ['/{id}', 'GET'],
        'edit' => ['/{id}', 'PATCH'],
        'delete' => ['/{id}', 'DELETE'],
    ];

    public function __construct(
        private readonly ResourceRegistry $registry,
    ) {
        parent::__construct();
    }

    public function load(mixed $resource, ?string $type = null): RouteCollection
    {
        return self::API_TYPE === $type ? $this->api() : $this->pages();
    }

    public function supports(mixed $resource, ?string $type = null): bool
    {
        return self::TYPE === $type || self::API_TYPE === $type;
    }

    private function pages(): RouteCollection
    {
        $routes = new RouteCollection();
        foreach ($this->registry->files() as $file) {
            $routes->addResource(new FileResource($file));
        }

        foreach ($this->registry->names() as $name) {
            $definition = $this->registry->get($name);
            // "new" is declared before "show", so /product/new never reads as an identifier
            foreach (self::PATHS as $action => [$suffix, $methods]) {
                $action = Action::from($action);
                if (!$definition->hasAction($action)) {
                    continue;
                }

                $route = new Route(
                    '/' . $name . $suffix,
                    ['_controller' => $definition->getController() . '::' . $action->value, '_core_resource' => $name],
                    str_contains($suffix, '{id}') ? ['id' => self::ID_REQUIREMENT] : [],
                    methods: $methods,
                );
                $routes->add($definition->routeName($action), $route);
            }

            // Actions on the items checked in the list: POST only, the controller checks each item
            if ([] !== $definition->getBulkActions()) {
                $routes->add($definition->bulkRouteName(), new Route(
                    '/' . $name . '/bulk',
                    ['_controller' => $definition->getController() . '::bulk', '_core_resource' => $name],
                    methods: ['POST'],
                ));
            }
        }

        return $routes;
    }

    private function api(): RouteCollection
    {
        $routes = new RouteCollection();
        $hasApi = false;
        foreach ($this->registry->files() as $file) {
            $routes->addResource(new FileResource($file));
        }

        foreach ($this->registry->names() as $name) {
            $definition = $this->registry->get($name);
            if (!$definition->hasApi()) {
                continue;
            }
            $hasApi = true;

            foreach (self::API_PATHS as $action => [$suffix, $method]) {
                $action = Action::from($action);
                if (!$definition->hasAction($action)) {
                    continue;
                }

                $route = new Route(
                    '/' . $name . $suffix,
                    ['_controller' => ApiController::class . '::' . $action->value, '_core_api' => $name, '_format' => 'json'],
                    '' === $suffix ? [] : ['id' => self::ID_REQUIREMENT],
                    methods: [$method],
                );
                $routes->add($definition->apiRouteName($action), $route);
            }

            if ([] !== $definition->getBulkActions()) {
                $routes->add($definition->apiBulkRouteName(), new Route(
                    '/' . $name . '/bulk',
                    ['_controller' => ApiController::class . '::bulk', '_core_api' => $name, '_format' => 'json'],
                    methods: ['POST'],
                ));
            }
        }

        if ($hasApi) {
            $routes->add('core_api_autocomplete', new Route(
                '/autocomplete/{resource}/{property}',
                ['_controller' => ApiController::class . '::autocomplete', '_core_api' => '', '_format' => 'json'],
                ['resource' => '[a-z][a-z0-9_]{0,63}', 'property' => '[A-Za-z][A-Za-z0-9_]{0,63}'],
                methods: ['GET'],
            ));
            $routes->add('core_api_openapi', new Route(
                '/openapi.json',
                ['_controller' => ApiController::class . '::openapi', '_core_api' => '', '_format' => 'json'],
                methods: ['GET'],
            ));
        }

        return $routes;
    }
}

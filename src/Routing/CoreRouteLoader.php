<?php

declare(strict_types=1);

namespace CrudKit\Bundle\Routing;

use CrudKit\Bundle\Routing\Resource\ResourceRouteLoader;
use Symfony\Component\Config\Loader\Loader;
use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\DependencyInjection\Config\ContainerParametersResource;
use Symfony\Component\Routing\RouteCollection;

/**
 * Every route of the core, as the configuration asks: the back-office under crud_kit.route_prefix
 * unless crud_kit.admin is disabled, the API under crud_kit.api.prefix. What is disabled has no
 * route at all, so nothing is left to protect.
 */
#[AutoconfigureTag('routing.loader')]
final class CoreRouteLoader extends Loader
{
    public const string TYPE = 'crud_kit';

    public function __construct(
        #[Autowire(param: 'crud_kit.admin.enabled')]
        private readonly bool $admin,
        #[Autowire(param: 'crud_kit.route_prefix')]
        private readonly string $adminPrefix,
        #[Autowire(param: 'crud_kit.api.prefix')]
        private readonly string $apiPrefix,
        #[Autowire(param: 'crud_kit.api.auth.enabled')]
        private readonly bool $apiAuth,
        #[Autowire(param: 'crud_kit.api.admin')]
        private readonly bool $apiAdmin,
        #[Autowire(param: 'crud_kit.impersonation.enabled')]
        private readonly bool $impersonation,
        #[Autowire(param: 'crud_kit.vault.enabled')]
        private readonly bool $vault,
    ) {
        parent::__construct();
    }

    public function load(mixed $resource, ?string $type = null): RouteCollection
    {
        $routes = new RouteCollection();
        // In debug, a change of the configuration rebuilds the routes
        $routes->addResource(new ContainerParametersResource([
            'crud_kit.admin.enabled' => $this->admin,
            'crud_kit.route_prefix' => $this->adminPrefix,
            'crud_kit.api.prefix' => $this->apiPrefix,
            'crud_kit.api.auth.enabled' => $this->apiAuth,
            'crud_kit.api.admin' => $this->apiAdmin,
            'crud_kit.impersonation.enabled' => $this->impersonation,
            'crud_kit.vault.enabled' => $this->vault,
        ]));

        // The API first: under the back-office prefix, its paths win over those of the pages
        $controllers = [...$this->apiAuth ? ['ApiAuthController', 'ApiAccountController'] : [], ...$this->apiAdmin ? ['ApiSecurityController'] : [], ...$this->apiAuth && $this->impersonation ? ['ApiImpersonationController'] : [], ...$this->apiAuth && $this->vault ? ['ApiVaultController'] : []];
        foreach ($controllers as $controller) {
            $routes->addCollection($this->routes(__DIR__ . '/../Controller/Api/' . $controller . '.php', 'attribute', $this->apiPrefix));
        }
        $routes->addCollection($this->routes('.', ResourceRouteLoader::API_TYPE, $this->apiPrefix));
        if ($this->admin) {
            if ($this->impersonation) {
                $routes->addCollection($this->routes(__DIR__ . '/../Controller/Access/ImpersonationController.php', 'attribute', $this->adminPrefix));
            }
            if ($this->vault) {
                $routes->addCollection($this->routes(__DIR__ . '/../Controller/User/VaultController.php', 'attribute', $this->adminPrefix));
            }
            $routes->addCollection($this->routes(\dirname(__DIR__, 2) . '/config/routes/admin.php', 'php', $this->adminPrefix));
            $routes->addCollection($this->routes('.', ResourceRouteLoader::TYPE, $this->adminPrefix));
        }

        return $routes;
    }

    public function supports(mixed $resource, ?string $type = null): bool
    {
        return self::TYPE === $type;
    }

    private function routes(string $resource, string $type, string $prefix): RouteCollection
    {
        $routes = $this->import($resource, $type);
        if (!$routes instanceof RouteCollection) {
            throw new \LogicException(\sprintf('No route in "%s".', $resource));
        }
        $routes->addPrefix($prefix);

        return $routes;
    }
}

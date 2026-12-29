<?php

declare(strict_types=1);

namespace CrudKit\Bundle\Tests\App;

use CrudKit\Bundle\CrudKitBundle;
use DAMA\DoctrineTestBundle\DAMADoctrineTestBundle;
use Doctrine\Bundle\DoctrineBundle\DoctrineBundle;
use Scheb\TwoFactorBundle\SchebTwoFactorBundle;
use Symfony\Bundle\FrameworkBundle\FrameworkBundle;
use Symfony\Bundle\FrameworkBundle\Kernel\MicroKernelTrait;
use Symfony\Bundle\SecurityBundle\SecurityBundle;
use Symfony\Bundle\TwigBundle\TwigBundle;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\HttpKernel\Kernel as BaseKernel;
use Symfony\Component\Routing\Loader\Configurator\RoutingConfigurator;
use Symfony\UX\TwigComponent\TwigComponentBundle;

/**
 * Minimal host application used by the functional tests (and `tests/console` for the linters).
 */
final class Kernel extends BaseKernel
{
    use MicroKernelTrait;

    public function registerBundles(): iterable
    {
        yield new FrameworkBundle();
        yield new TwigBundle();
        yield new SecurityBundle();
        yield new DoctrineBundle();
        yield new DAMADoctrineTestBundle();
        yield new SchebTwoFactorBundle();
        yield new TwigComponentBundle();
        yield new CrudKitBundle();
    }

    public function getProjectDir(): string
    {
        return __DIR__;
    }

    /**
     * TEST_TOKEN separates test runs made at the same time (database too: see framework.php).
     */
    public function getCacheDir(): string
    {
        $token = getenv('TEST_TOKEN');

        return \dirname(__DIR__, 2) . '/var/tests/cache' . (false === $token ? '' : $token) . '/' . $this->environment;
    }

    public function getLogDir(): string
    {
        return \dirname(__DIR__, 2) . '/var/tests/log';
    }

    protected function configureContainer(ContainerConfigurator $container): void
    {
        $container->import(__DIR__ . '/config/packages/*.php');
        $services = $container->services()->defaults()->autowire()->autoconfigure();
        foreach (['Bulk', 'Controller', 'Dashboard', 'Doctrine', 'Entity', 'Form', 'HttpClient', 'Menu', 'Resource', 'Slot', 'User'] as $namespace) {
            $services->load('CrudKit\\Bundle\\Tests\\App\\' . $namespace . '\\', __DIR__ . '/' . $namespace . '/');
        }
    }

    protected function configureRoutes(RoutingConfigurator $routes): void
    {
        $routes->import('@CrudKitBundle/config/routes.php');
        // Like the config/routes.yaml of a Symfony application, loaded after config/routes/
        $routes->import('routing.controllers');
    }
}

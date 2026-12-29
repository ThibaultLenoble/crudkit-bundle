<?php

declare(strict_types=1);

namespace CrudKit\Bundle\Tests\Functional;

use Doctrine\DBAL\Connection;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Routing\RouterInterface;

final class KernelBootTest extends KernelTestCase
{
    public function testHostApplicationBootsWithTheBundle(): void
    {
        self::bootKernel();

        self::assertSame('/admin', self::getContainer()->getParameter('crud_kit.route_prefix'));
    }

    public function testEveryRouteOfTheBundleIsUnderThePrefix(): void
    {
        self::bootKernel();
        $router = self::getContainer()->get('router');
        self::assertInstanceOf(RouterInterface::class, $router);

        $paths = [];
        foreach ($router->getRouteCollection() as $name => $route) {
            if (str_starts_with($name, 'core_')) {
                $paths[$name] = $route->getPath();
            }
        }

        self::assertArrayHasKey('core_security_roles', $paths);
        self::assertSame([], array_filter($paths, static fn (string $path): bool => !str_starts_with($path, '/admin/')));
    }

    public function testTestsUseTheirOwnDatabase(): void
    {
        self::bootKernel();
        $connection = self::getContainer()->get('doctrine.dbal.default_connection');
        self::assertInstanceOf(Connection::class, $connection);

        self::assertMatchesRegularExpression('/_test\d*$/', (string) $connection->getDatabase());
    }
}

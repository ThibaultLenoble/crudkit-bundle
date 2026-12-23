<?php

declare(strict_types=1);

namespace Tlenoble\CoreBundle\Tests\Unit\Access;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Definition;
use Tlenoble\CoreBundle\Access\PermissionRegistry;
use Tlenoble\CoreBundle\DependencyInjection\Access\PermissionPass;

final class PermissionPassTest extends TestCase
{
    public function testDeclaredPermissionsReachTheRegistry(): void
    {
        $container = $this->container([
            ['name' => 'report.export', 'label' => 'Export', 'group' => 'reports', 'roles' => ['ROLE_ADMIN', 'ROLE_SUPER_ADMIN'], 'translationDomain' => 'resources'],
        ]);

        self::assertSame(
            ['report.export' => ['label' => 'Export', 'group' => 'reports', 'roles' => ['ROLE_ADMIN'], 'translationDomain' => 'resources']],
            $container->getDefinition(PermissionRegistry::class)->getArgument('$permissions'),
        );
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function invalidNames(): iterable
    {
        yield 'no dot' => ['export'];
        yield 'capitals' => ['Report.Export'];
        yield 'core namespace' => ['core.security.manage'];
        yield 'resource action' => ['product.delete'];
        yield 'empty' => [''];
    }

    #[DataProvider('invalidNames')]
    public function testInvalidNameIsRejected(string $name): void
    {
        $this->expectException(\LogicException::class);

        $this->container([['name' => $name]]);
    }

    public function testDuplicateIsRejected(): void
    {
        $this->expectException(\LogicException::class);

        $this->container([['name' => 'report.export'], ['name' => 'report.export']]);
    }

    /**
     * @param list<array<string, mixed>> $tags
     */
    private function container(array $tags): ContainerBuilder
    {
        $container = new ContainerBuilder();
        $container->setDefinition(PermissionRegistry::class, new Definition(PermissionRegistry::class));
        $service = new Definition(\stdClass::class);
        foreach ($tags as $tag) {
            $service->addTag(PermissionPass::TAG, $tag);
        }
        $container->setDefinition('app.service', $service);
        new PermissionPass()->process($container);

        return $container;
    }
}

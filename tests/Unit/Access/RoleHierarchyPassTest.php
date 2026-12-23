<?php

declare(strict_types=1);

namespace Tlenoble\CoreBundle\Tests\Unit\Access;

use PHPUnit\Framework\TestCase;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Definition;
use Symfony\Component\DependencyInjection\Reference;
use Symfony\Component\Security\Core\Authorization\Voter\RoleHierarchyVoter;
use Symfony\Component\Security\Core\Authorization\Voter\RoleVoter;
use Symfony\Component\Security\Core\Role\RoleHierarchy as SymfonyRoleHierarchy;
use Tlenoble\CoreBundle\Access\RoleHierarchy;
use Tlenoble\CoreBundle\DependencyInjection\Access\RoleHierarchyPass;

final class RoleHierarchyPassTest extends TestCase
{
    public function testHierarchyVoterIsUsedEvenWithoutAConfiguredHierarchy(): void
    {
        // What SecurityBundle leaves when security.yaml sets no role_hierarchy
        $container = new ContainerBuilder();
        $container->setDefinition('security.role_hierarchy', new Definition(SymfonyRoleHierarchy::class));
        $container->setDefinition('security.access.simple_role_voter', new Definition(RoleVoter::class));
        $container->setDefinition(RoleHierarchy::class, new Definition(RoleHierarchy::class));

        new RoleHierarchyPass()->process($container);

        $voter = $container->getDefinition('security.access.simple_role_voter');
        self::assertSame(RoleHierarchyVoter::class, $voter->getClass());
        self::assertEquals([new Reference('security.role_hierarchy')], $voter->getArguments());
        self::assertSame([], $container->getParameter('security.role_hierarchy.roles'));
        self::assertSame(['ROLE_ADMIN'], $container->getDefinition(RoleHierarchy::class)->getArgument('$staticRoles'));
    }

    public function testConfiguredRolesAreKnown(): void
    {
        $container = new ContainerBuilder();
        $container->setParameter('security.role_hierarchy.roles', ['ROLE_ADMIN' => ['ROLE_EDITOR']]);
        $container->setParameter('tlenoble_core.api.role', 'ROLE_API');
        $container->setDefinition('security.role_hierarchy', new Definition(SymfonyRoleHierarchy::class));
        $container->setDefinition('security.access.role_hierarchy_voter', new Definition(RoleHierarchyVoter::class));
        $container->setDefinition(RoleHierarchy::class, new Definition(RoleHierarchy::class));

        new RoleHierarchyPass()->process($container);

        self::assertSame(['ROLE_ADMIN', 'ROLE_API', 'ROLE_EDITOR'], $container->getDefinition(RoleHierarchy::class)->getArgument('$staticRoles'));
    }
}

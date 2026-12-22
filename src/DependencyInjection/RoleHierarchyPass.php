<?php

declare(strict_types=1);

namespace Tlenoble\CoreBundle\DependencyInjection;

use Symfony\Component\DependencyInjection\Compiler\CompilerPassInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Reference;
use Symfony\Component\Security\Core\Authorization\Voter\RoleHierarchyVoter;
use Tlenoble\CoreBundle\Security\Permission\RoleHierarchy;

/**
 * Roles of the back-office can inherit others even when security.yaml sets no hierarchy:
 * SecurityBundle then keeps only the plain role voter, so the hierarchy voter is put back.
 */
final class RoleHierarchyPass implements CompilerPassInterface
{
    public function process(ContainerBuilder $container): void
    {
        if (!$container->has('security.role_hierarchy') || !$container->hasDefinition(RoleHierarchy::class)) {
            return;
        }

        $configured = $container->hasParameter('security.role_hierarchy.roles') ? $container->getParameter('security.role_hierarchy.roles') : [];
        if (!$container->hasParameter('security.role_hierarchy.roles')) {
            $container->setParameter('security.role_hierarchy.roles', []);
        }

        $roles = ['ROLE_ADMIN'];
        if ($container->hasParameter('tlenoble_core.api.role') && \is_string($apiRole = $container->getParameter('tlenoble_core.api.role'))) {
            $roles[] = $apiRole;
        }
        foreach (\is_array($configured) ? $configured : [] as $role => $children) {
            $roles[] = (string) $role;
            foreach (\is_array($children) ? $children : [] as $child) {
                if (\is_string($child)) {
                    $roles[] = $child;
                }
            }
        }
        $container->getDefinition(RoleHierarchy::class)->setArgument('$staticRoles', array_values(array_unique($roles)));

        // Changed in place: the voters are already collected (and wrapped in debug) by now
        if (!$container->hasDefinition('security.access.role_hierarchy_voter') && $container->hasDefinition('security.access.simple_role_voter')) {
            $container->getDefinition('security.access.simple_role_voter')
                ->setClass(RoleHierarchyVoter::class)
                ->setArguments([new Reference('security.role_hierarchy')]);
        }
    }
}

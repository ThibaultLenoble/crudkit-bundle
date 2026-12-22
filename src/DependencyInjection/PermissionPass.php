<?php

declare(strict_types=1);

namespace Tlenoble\CoreBundle\DependencyInjection;

use Symfony\Component\DependencyInjection\Compiler\CompilerPassInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Tlenoble\CoreBundle\Resource\Action;
use Tlenoble\CoreBundle\Security\Permission\PermissionRegistry;
use Tlenoble\CoreBundle\Security\Permission\SecurityModel;

/**
 * Collects the #[AsPermission] declarations into the permission registry.
 */
final class PermissionPass implements CompilerPassInterface
{
    public const string TAG = 'tlenoble_core.permission';
    private const string NAME = '/^[a-z][a-z0-9_]*(\.[a-z][a-z0-9_]*)+$/';

    public function process(ContainerBuilder $container): void
    {
        if (!$container->hasDefinition(PermissionRegistry::class)) {
            return;
        }

        $actions = array_map(static fn (Action $action): string => $action->value, Action::cases());
        $permissions = [];
        foreach ($container->findTaggedServiceIds(self::TAG) as $id => $tags) {
            foreach ($tags as $tag) {
                $name = \is_array($tag) && \is_string($tag['name'] ?? null) ? $tag['name'] : '';
                // "report.edit" would read as the edit action of a resource named "report"
                $last = substr($name, (int) strrpos($name, '.') + 1);
                if (1 !== preg_match(self::NAME, $name) || str_starts_with($name, 'core.') || \in_array($last, $actions, true)) {
                    throw new \LogicException(\sprintf(
                        'Invalid permission "%s" on "%s": dotted lowercase words like "report.export", not starting with "core." nor ending with a resource action (%s).',
                        $name,
                        $id,
                        implode(', ', $actions),
                    ));
                }
                if (isset($permissions[$name])) {
                    throw new \LogicException(\sprintf('The permission "%s" is declared twice.', $name));
                }
                $roles = \is_array($tag['roles'] ?? null) ? array_values(array_filter($tag['roles'], \is_string(...))) : [];
                $permissions[$name] = [
                    'label' => \is_string($tag['label'] ?? null) ? $tag['label'] : null,
                    'group' => \is_string($tag['group'] ?? null) ? $tag['group'] : 'application',
                    'roles' => array_values(array_diff($roles, [SecurityModel::SUPER_ADMIN])),
                    'translationDomain' => \is_string($tag['translationDomain'] ?? null) ? $tag['translationDomain'] : 'resources',
                ];
            }
        }
        ksort($permissions);

        $container->getDefinition(PermissionRegistry::class)->setArgument('$permissions', $permissions);
    }
}

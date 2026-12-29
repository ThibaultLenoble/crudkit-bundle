<?php

declare(strict_types=1);

namespace CrudKit\Bundle\DependencyInjection\Audit;

use CrudKit\Bundle\Audit\Attribute\Sensitive;
use CrudKit\Bundle\DependencyInjection\Resource\EncryptedProperty;
use CrudKit\Bundle\DependencyInjection\Resource\ListAttributeReader;
use CrudKit\Bundle\Entity\Access\Permission;
use CrudKit\Bundle\Entity\Access\Role;
use CrudKit\Bundle\Entity\Api\ApiToken;
use CrudKit\Bundle\Entity\Vault\Vault;
use CrudKit\Bundle\Entity\Vault\VaultReader;
use CrudKit\Bundle\EventListener\Audit\AuditListener;
use CrudKit\Bundle\Resource\ItemOwnership;
use CrudKit\Bundle\Resource\ResourceDefinition;
use CrudKit\Bundle\Resource\ResourceRegistry;
use Symfony\Component\DependencyInjection\Compiler\CompilerPassInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;

/**
 * Entities of the activity log, compiled once: those of the resources that keep audit() on,
 * the user, the roles, the permissions and the API tokens. For each one, its name in the log
 * and its #[Sensitive] or encrypted properties. Runs after ResourcePass, which compiles the definitions.
 */
final class AuditPass implements CompilerPassInterface
{
    private const array CORE_ENTITIES = [Role::class => 'role', Permission::class => 'permission', ApiToken::class => 'api_token', Vault::class => 'vault', VaultReader::class => 'vault_reader'];

    public function process(ContainerBuilder $container): void
    {
        if (!$container->hasDefinition(AuditListener::class)) {
            return;
        }

        /** @var array<string, string> $entities entity class => name in the log */
        $entities = [];
        $definitions = $container->hasDefinition(ResourceRegistry::class) ? $container->getDefinition(ResourceRegistry::class)->getArgument('$definitions') : [];
        /** @var array<string, array<string, mixed>> $compiled written by ResourcePass, with toArray() */
        $compiled = \is_array($definitions) ? $definitions : [];
        foreach ($compiled as $data) {
            // Read through the definition, as at runtime, not through the keys of its array
            $definition = ResourceDefinition::fromArray($data);
            if ($definition->isAudited()) {
                $entities[$definition->getEntityClass()] ??= $definition->getName();
            }
        }
        $userClass = $container->getParameterBag()->resolveValue('%crud_kit.user_class%');
        if (\is_string($userClass)) {
            $entities[$userClass] ??= 'user';
        }
        foreach (self::CORE_ENTITIES as $class => $name) {
            $entities[$class] ??= $name;
        }

        // What someone keeps for themselves is not told by the log: an item with an owner is wholly sensitive
        $owned = $container->hasDefinition(ItemOwnership::class) ? $container->getDefinition(ItemOwnership::class)->getArguments()['$owned'] ?? [] : [];
        $audited = [];
        foreach ($entities as $class => $name) {
            $reflection = $container->getReflectionClass($class);
            if (!$reflection instanceof \ReflectionClass) {
                continue;
            }
            ListAttributeReader::track($container, $reflection);
            $private = \is_array($owned) && isset($owned[$reflection->getName()]);
            $sensitive = [];
            foreach (ListAttributeReader::properties($reflection) as $property) {
                if ($private || [] !== $property->getAttributes(Sensitive::class) || EncryptedProperty::is($property, $container)) {
                    $sensitive[] = $property->getName();
                }
            }
            $audited[$reflection->getName()] = ['type' => $name, 'sensitive' => $sensitive];
        }
        ksort($audited);

        $container->getDefinition(AuditListener::class)->setArgument('$audited', $audited);
    }
}

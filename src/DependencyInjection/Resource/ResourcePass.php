<?php

declare(strict_types=1);

namespace CrudKit\Bundle\DependencyInjection\Resource;

use CrudKit\Bundle\Audit\AuditResource;
use CrudKit\Bundle\Controller\Resource\CrudController;
use CrudKit\Bundle\Entity\User\AbstractUser;
use CrudKit\Bundle\Resource\Action;
use CrudKit\Bundle\Resource\Attribute\Owner;
use CrudKit\Bundle\Resource\Bulk\BulkActionInterface;
use CrudKit\Bundle\Resource\Field;
use CrudKit\Bundle\Resource\Filter\FilterField;
use CrudKit\Bundle\Resource\Filter\FilterTypeInterface;
use CrudKit\Bundle\Resource\ItemOwnership;
use CrudKit\Bundle\Resource\ResourceDefinition;
use CrudKit\Bundle\Resource\ResourceInterface;
use CrudKit\Bundle\Resource\ResourceRegistry;
use CrudKit\Bundle\Validator\Vault\Sealed;
use Symfony\Component\DependencyInjection\Compiler\CompilerPassInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Exception\InvalidArgumentException;
use Symfony\Component\Form\FormTypeInterface;

/**
 * Calls ResourceInterface::definition() once, at compile time, checks it and stores the result
 * in the registry: a mistake in a definition breaks the build, not a page in production.
 */
final class ResourcePass implements CompilerPassInterface
{
    public const string TAG = 'crud_kit.resource';

    /**
     * Names used by the core routes under the same prefix.
     */
    private const array RESERVED_NAMES = ['login', 'logout', 'api', 'password', '2fa', 'account', 'security', 'impersonation'];

    public function process(ContainerBuilder $container): void
    {
        if (!$container->hasDefinition(ResourceRegistry::class)) {
            return;
        }

        $filterTypes = [];
        foreach ($container->findTaggedServiceIds(FilterTypeInterface::TAG) as $tags) {
            foreach ($tags as $tag) {
                if (\is_array($tag) && \is_string($tag['name'] ?? null)) {
                    $filterTypes[] = $tag['name'];
                }
            }
        }

        $bulkActions = $this->bulkActions($container);

        $definitions = [];
        $files = [];
        $owned = [];
        foreach (array_keys($container->findTaggedServiceIds(self::TAG)) as $serviceId) {
            $class = $container->getDefinition($serviceId)->getClass() ?? $serviceId;
            $reflection = $container->getReflectionClass($class);
            if (!$reflection instanceof \ReflectionClass || !$reflection->implementsInterface(ResourceInterface::class)) {
                throw new InvalidArgumentException(\sprintf('Service "%s" is tagged "%s" but does not implement %s.', $serviceId, self::TAG, ResourceInterface::class));
            }

            /** @var class-string<ResourceInterface> $resourceClass */
            $resourceClass = $reflection->getName();
            $definition = $resourceClass::definition();
            $entity = $container->getReflectionClass($definition->getEntityClass());
            if ($entity instanceof \ReflectionClass) {
                // #[Sortable] and #[Searchable] of the entity join the definition
                $definition = ListAttributeReader::apply($definition, $entity);
                ListAttributeReader::track($container, $entity);
            }
            if (AuditResource::NAME === $definition->getName() && $container->hasParameter('crud_kit.api.admin') && true === $container->getParameter('crud_kit.api.admin')) {
                $definition = $definition->api();
            }
            foreach ($bulkActions[$definition->getName()] ?? [] as $bulk) {
                $definition = $definition->withBulkAction($bulk['name'], $bulk['label'], $bulk['requires'], $bulk['translationDomain']);
            }
            unset($bulkActions[$definition->getName()]);
            $this->check($definition, $resourceClass, $container);
            foreach ($definition->getFilters() as $filter) {
                if (!\in_array($filter->type, $filterTypes, true)) {
                    $message = 'Resource %s: filter "%s" has the type "%s", which no #[AsFilterType] declares.';

                    throw new InvalidArgumentException(\sprintf($message, $resourceClass, $filter->path, $filter->type));
                }
            }

            $name = $definition->getName();
            if (isset($definitions[$name])) {
                throw new InvalidArgumentException(\sprintf('Two resources are named "%s".', $name));
            }

            $definitions[$name] = $definition->toArray();
            $owned += self::owned($definition, $container);
            $file = $reflection->getFileName();
            if (false !== $file) {
                $files[] = $file;
            }

            // Only the compiled definition is used at runtime
            $container->removeDefinition($serviceId);
        }

        foreach ($bulkActions as $resource => $actions) {
            throw new InvalidArgumentException(\sprintf('#[AsBulkAction] on %s: no resource is named "%s".', $actions[0]['class'] ?? '?', $resource));
        }

        ksort($definitions);
        $container->getDefinition(ResourceRegistry::class)
            ->setArgument('$definitions', $definitions)
            ->setArgument('$files', $files);
        if ($container->hasDefinition(ItemOwnership::class)) {
            $container->getDefinition(ItemOwnership::class)->setArgument('$owned', $owned);
        }
    }

    /**
     * The #[Owner] of the entity of a resource and of those its filters and forms search in.
     *
     * @return array<string, string> entity class => property
     */
    private static function owned(ResourceDefinition $definition, ContainerBuilder $container): array
    {
        $classes = [
            $definition->getEntityClass(),
            ...array_column($definition->getAutocompletes(), 'class'),
            ...array_map(static fn (FilterField $filter): string => $filter->option('class') ?? '', $definition->getFilters()),
        ];
        $owned = [];
        foreach (array_unique($classes) as $class) {
            $entity = '' === $class ? null : $container->getReflectionClass($class, false);
            if (!$entity instanceof \ReflectionClass) {
                continue;
            }
            foreach (ListAttributeReader::properties($entity) as $property) {
                if ([] === $property->getAttributes(Owner::class)) {
                    continue;
                }
                if (true !== ListAttributeReader::associationClass($property)?->isSubclassOf(AbstractUser::class)) {
                    throw new InvalidArgumentException(\sprintf('%s::$%s: #[Owner] is for an association to one user.', $class, $property->getName()));
                }
                if (isset($owned[$class])) {
                    throw new InvalidArgumentException(\sprintf('%s has two #[Owner].', $class));
                }
                $owned[$class] = $property->getName();
            }
            ListAttributeReader::track($container, $entity);
        }

        return $owned;
    }

    private function check(ResourceDefinition $definition, string $resourceClass, ContainerBuilder $container): void
    {
        $fail = static fn (string $message): InvalidArgumentException => new InvalidArgumentException(\sprintf('Resource %s: %s', $resourceClass, $message));

        if (\in_array($definition->getName(), self::RESERVED_NAMES, true)) {
            throw $fail(\sprintf('the name "%s" is reserved by the core routes.', $definition->getName()));
        }

        $entity = $container->getReflectionClass($definition->getEntityClass());
        if (!$entity instanceof \ReflectionClass) {
            throw $fail(\sprintf('entity class "%s" not found.', $definition->getEntityClass()));
        }

        $formType = $definition->getFormType();
        if (null !== $formType && true !== $container->getReflectionClass($formType)?->implementsInterface(FormTypeInterface::class)) {
            throw $fail(\sprintf('form type "%s" not found or not a form type.', $formType));
        }

        foreach ([Action::New, Action::Edit] as $form) {
            $target = $definition->getRedirectAfter($form);
            if ($definition->hasAction($form) && Action::Show !== $target && !$definition->hasAction($target)) {
                throw $fail(\sprintf('after "%s", the page "%s" is not an action of the resource.', $form->value, $target->value));
            }
        }

        if (!is_a($definition->getController(), CrudController::class, true)) {
            throw $fail(\sprintf('controller "%s" must extend %s.', $definition->getController(), CrudController::class));
        }

        $paths = array_merge(
            array_map(static fn (Field $field): string => $field->path, [...$definition->getListFields(), ...$definition->getShowFields()]),
            $definition->getSearchFields(),
            $definition->getSortablePaths(),
            array_map(static fn (FilterField $filter): string => $filter->path, $definition->getFilters()),
            $definition->getBulkEditFields(),
        );
        foreach ($paths as $path) {
            $property = new Field($path)->property();
            if (!$entity->hasProperty($property)) {
                throw $fail(\sprintf('field "%s": %s has no property "%s".', $path, $entity->getName(), $property));
            }
        }

        $compared = [
            ...$definition->getSearchFields(),
            ...$definition->getSortablePaths(),
            ...null !== $definition->getSortField() ? [$definition->getSortField()] : [],
            ...array_map(static fn (FilterField $filter): string => $filter->path, $definition->getFilters()),
        ];
        foreach ($definition->getAutocompletes() as $property => $autocomplete) {
            $compared[] = $property . '.' . $autocomplete['label'];
        }
        foreach ($compared as $path) {
            if (EncryptedProperty::isPath($path, $entity, $container)) {
                throw $fail(\sprintf('"%s" is encrypted, so the database can neither search, sort nor filter it.', $path));
            }
        }

        foreach ($definition->getBulkEditFields() as $path) {
            if ([] !== $entity->getProperty(new Field($path)->property())->getAttributes(Sealed::class)) {
                throw $fail(\sprintf('bulkEdit(): "%s" is sealed, only the author of each item can change it.', $path));
            }
        }

        foreach ($definition->getBulkActions() as $name => $bulk) {
            if (!$definition->hasAction($bulk['requires'])) {
                throw $fail(\sprintf('bulk action "%s" requires the "%s" action, which the resource does not have.', $name, $bulk['requires']->value));
            }
        }

        if ([] !== $definition->getBulkEditFields() && !$definition->hasAction(Action::Edit)) {
            throw $fail('bulkEdit() needs the edit action.');
        }

        $filterPaths = array_map(static fn (FilterField $filter): string => $filter->path, $definition->getFilters());
        foreach ($definition->getPrimaryFilterPaths() as $path) {
            if (!\in_array($path, $filterPaths, true)) {
                throw $fail(\sprintf('primaryFilters(): "%s" is not a filter of the resource.', $path));
            }
        }

        if ([] === $definition->getListFields()) {
            throw $fail('at least one list field is needed (listField()).');
        }
    }

    /**
     * #[AsBulkAction] services, by resource name, checked.
     *
     * @return array<string, list<array{class: string, name: string, label: string, requires: Action, translationDomain: string}>>
     */
    private function bulkActions(ContainerBuilder $container): array
    {
        $actions = [];
        foreach ($container->findTaggedServiceIds(BulkActionInterface::TAG) as $serviceId => $tags) {
            $class = $container->getDefinition($serviceId)->getClass() ?? $serviceId;
            if (true !== $container->getReflectionClass($class)?->implementsInterface(BulkActionInterface::class)) {
                throw new InvalidArgumentException(\sprintf('#[AsBulkAction] on %s: the class must implement %s.', $class, BulkActionInterface::class));
            }
            foreach ($tags as $tag) {
                if (!\is_array($tag)) {
                    continue;
                }
                $resource = \is_string($tag['resource'] ?? null) ? $tag['resource'] : '';
                $name = \is_string($tag['name'] ?? null) ? $tag['name'] : '';
                $requires = Action::tryFrom(\is_string($tag['requires'] ?? null) ? $tag['requires'] : '');
                if (1 !== preg_match(ResourceDefinition::NAME_PATTERN, $name) || \in_array($name, ['delete', 'edit'], true)) {
                    $message = '#[AsBulkAction] on %s: invalid name "%s" (lowercase letters, digits and _, not "delete" nor "edit").';

                    throw new InvalidArgumentException(\sprintf($message, $class, $name));
                }
                if (null === $requires || !$requires->needsSubject()) {
                    throw new InvalidArgumentException(\sprintf('#[AsBulkAction] on %s: "requires" must be an item action (show, edit or delete).', $class));
                }
                $actions[$resource][] = [
                    'class' => $class,
                    'name' => $name,
                    'label' => \is_string($tag['label'] ?? null) ? $tag['label'] : $name,
                    'requires' => $requires,
                    'translationDomain' => \is_string($tag['translationDomain'] ?? null) ? $tag['translationDomain'] : 'resources',
                ];
            }
        }

        return $actions;
    }
}

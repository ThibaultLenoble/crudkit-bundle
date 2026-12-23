<?php

declare(strict_types=1);

namespace Tlenoble\CoreBundle\DependencyInjection\Resource;

use Symfony\Component\DependencyInjection\Compiler\CompilerPassInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Exception\InvalidArgumentException;
use Symfony\Component\Form\FormTypeInterface;
use Tlenoble\CoreBundle\Controller\Resource\CrudController;
use Tlenoble\CoreBundle\Resource\Action;
use Tlenoble\CoreBundle\Resource\Field;
use Tlenoble\CoreBundle\Resource\Filter\FilterField;
use Tlenoble\CoreBundle\Resource\Filter\FilterTypeInterface;
use Tlenoble\CoreBundle\Resource\ResourceDefinition;
use Tlenoble\CoreBundle\Resource\ResourceInterface;
use Tlenoble\CoreBundle\Resource\ResourceRegistry;

/**
 * Calls ResourceInterface::definition() once, at compile time, checks it and stores the result
 * in the registry: a mistake in a definition breaks the build, not a page in production.
 */
final class ResourcePass implements CompilerPassInterface
{
    public const string TAG = 'tlenoble_core.resource';

    /**
     * Names used by the core routes under the same prefix.
     */
    private const array RESERVED_NAMES = ['login', 'logout', 'api', 'password', '2fa', 'account', 'security'];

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

        $definitions = [];
        $files = [];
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
            }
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
            $file = $reflection->getFileName();
            if (false !== $file) {
                $files[] = $file;
            }

            // Only the compiled definition is used at runtime
            $container->removeDefinition($serviceId);
        }

        ksort($definitions);
        $container->getDefinition(ResourceRegistry::class)
            ->setArgument('$definitions', $definitions)
            ->setArgument('$files', $files);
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
        );
        foreach ($paths as $path) {
            $property = new Field($path)->property();
            if (!$entity->hasProperty($property)) {
                throw $fail(\sprintf('field "%s": %s has no property "%s".', $path, $entity->getName(), $property));
            }
        }

        if ([] === $definition->getListFields()) {
            throw $fail('at least one list field is needed (listField()).');
        }
    }
}

<?php

declare(strict_types=1);

namespace Tlenoble\CoreBundle\DependencyInjection;

use Doctrine\ORM\Mapping\ManyToOne;
use Doctrine\ORM\Mapping\OneToOne;
use Symfony\Component\DependencyInjection\Exception\InvalidArgumentException;
use Tlenoble\CoreBundle\Resource\Attribute\Searchable;
use Tlenoble\CoreBundle\Resource\Attribute\Sortable;
use Tlenoble\CoreBundle\Resource\ResourceDefinition;

/**
 * Adds to a definition, at compile time, the #[Sortable] and #[Searchable] properties of its
 * entity. A wrong path or a search on a non-text property breaks the build with a clear message.
 */
final class ListAttributeReader
{
    /**
     * @param \ReflectionClass<object> $entity
     */
    public static function apply(ResourceDefinition $definition, \ReflectionClass $entity): ResourceDefinition
    {
        $fail = static fn (\ReflectionProperty $property, string $message): InvalidArgumentException => new InvalidArgumentException(
            \sprintf('%s::$%s: %s', $entity->getName(), $property->getName(), $message),
        );

        foreach (self::properties($entity) as $property) {
            foreach ($property->getAttributes(Sortable::class) as $attribute) {
                $sortable = $attribute->newInstance();
                $path = self::path($property, $sortable->path, $fail);
                $definition = $definition->sortable($path);
                if (null !== $sortable->default && null === $definition->getSortField()) {
                    $definition = $definition->sortBy($path, $sortable->default);
                }
            }

            foreach ($property->getAttributes(Searchable::class) as $attribute) {
                $searchable = $attribute->newInstance();
                $path = self::path($property, $searchable->path, $fail);
                if (!self::isText(self::target($property, $searchable->path))) {
                    throw $fail($property, \sprintf('#[Searchable] needs a text property, "%s" is not one.', $path));
                }
                $definition = $definition->searchField($path, $searchable->mode);
            }
        }

        return $definition;
    }

    /**
     * Properties of the class and of its parents (a mapped superclass may declare them).
     *
     * @param \ReflectionClass<object> $class
     *
     * @return list<\ReflectionProperty>
     */
    private static function properties(\ReflectionClass $class): array
    {
        $properties = [];
        for ($current = $class; false !== $current; $current = $current->getParentClass()) {
            foreach ($current->getProperties() as $property) {
                $properties[$property->getName()] ??= $property;
            }
        }

        return array_values($properties);
    }

    /**
     * "name", or "category.name" for the field of an association.
     *
     * @param \Closure(\ReflectionProperty, string): InvalidArgumentException $fail
     */
    private static function path(\ReflectionProperty $property, ?string $targetField, \Closure $fail): string
    {
        $class = self::associationClass($property);
        if (null === $targetField) {
            if ($class instanceof \ReflectionClass) {
                throw $fail($property, 'on an association, name the field of the target to use ("path").');
            }

            return $property->getName();
        }

        if (!$class instanceof \ReflectionClass) {
            throw $fail($property, '"path" is only for an association to one entity.');
        }
        if (!$class->hasProperty($targetField)) {
            throw $fail($property, \sprintf('%s has no property "%s".', $class->getName(), $targetField));
        }

        return $property->getName() . '.' . $targetField;
    }

    private static function target(\ReflectionProperty $property, ?string $targetField): \ReflectionProperty
    {
        $class = self::associationClass($property);

        return !$class instanceof \ReflectionClass || null === $targetField ? $property : $class->getProperty($targetField);
    }

    /**
     * Target of a to-one association (#[ORM\ManyToOne] or #[ORM\OneToOne]): its targetEntity,
     * or the class of the property type.
     *
     * @return \ReflectionClass<object>|null
     */
    private static function associationClass(\ReflectionProperty $property): ?\ReflectionClass
    {
        $mapping = $property->getAttributes(ManyToOne::class)[0] ?? $property->getAttributes(OneToOne::class)[0] ?? null;
        if (null === $mapping) {
            return null;
        }

        $target = $mapping->getArguments()['targetEntity'] ?? null;
        $type = $property->getType();
        if (!\is_string($target) && $type instanceof \ReflectionNamedType && !$type->isBuiltin()) {
            $target = $type->getName();
        }

        return \is_string($target) && class_exists($target) ? new \ReflectionClass($target) : null;
    }

    private static function isText(\ReflectionProperty $property): bool
    {
        $type = $property->getType();

        return $type instanceof \ReflectionNamedType && 'string' === $type->getName();
    }
}

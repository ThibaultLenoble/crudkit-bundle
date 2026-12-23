<?php

declare(strict_types=1);

namespace CrudKit\Bundle\DependencyInjection\Resource;

use CrudKit\Bundle\Resource\Attribute\Autocomplete;
use CrudKit\Bundle\Resource\Attribute\Filter;
use CrudKit\Bundle\Resource\Attribute\Searchable;
use CrudKit\Bundle\Resource\Attribute\Sortable;
use CrudKit\Bundle\Resource\ResourceDefinition;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping\Column;
use Doctrine\ORM\Mapping\ManyToOne;
use Doctrine\ORM\Mapping\OneToOne;
use Symfony\Component\Config\Resource\FileResource;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Exception\InvalidArgumentException;

/**
 * Adds to a definition, at compile time, the #[Sortable], #[Searchable] and #[Filter]
 * properties of its entity. A wrong path or a search on a non-text property breaks the build with a clear message.
 */
final class ListAttributeReader
{
    /** Filter types that hold one value or one range: "multiple" means nothing to them */
    private const array SINGLE_VALUE_TYPES = ['boolean', 'text', 'number_range', 'date_range'];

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

            foreach ($property->getAttributes(Autocomplete::class) as $attribute) {
                $definition = self::autocomplete($definition, $property, $attribute->newInstance()->label, $fail);
            }

            foreach ($property->getAttributes(Filter::class) as $attribute) {
                $definition = self::filter($definition, $property, $attribute->newInstance(), $fail);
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
     * A searchable association: its label must be a text property of the target.
     *
     * @param \Closure(\ReflectionProperty, string): InvalidArgumentException $fail
     */
    private static function autocomplete(ResourceDefinition $definition, \ReflectionProperty $property, string $label, \Closure $fail): ResourceDefinition
    {
        $association = self::associationClass($property);
        if (!$association instanceof \ReflectionClass) {
            throw $fail($property, '#[Autocomplete] is only for an association to one entity.');
        }
        $type = $association->hasProperty($label) ? $association->getProperty($label)->getType() : null;
        if (!$type instanceof \ReflectionNamedType || 'string' !== $type->getName()) {
            throw $fail($property, \sprintf('the label "%s" of the autocompletion must be a string property of %s.', $label, $association->getName()));
        }

        return $definition->autocomplete($property->getName(), $association->getName(), $label);
    }

    /**
     * A filter, its type inferred from the property when not given.
     *
     * @param \Closure(\ReflectionProperty, string): InvalidArgumentException $fail
     */
    private static function filter(ResourceDefinition $definition, \ReflectionProperty $property, Filter $filter, \Closure $fail): ResourceDefinition
    {
        $association = self::associationClass($property);
        if ($association instanceof \ReflectionClass) {
            if (null !== $filter->path && !$association->hasProperty($filter->path)) {
                throw $fail($property, \sprintf('%s has no property "%s".', $association->getName(), $filter->path));
            }

            if (null !== $filter->path && $filter->autocomplete && null === $definition->getAutocomplete($property->getName())) {
                $definition = self::autocomplete($definition, $property, $filter->path, $fail);
            }

            $options = ['class' => $association->getName(), 'label' => $filter->path] + self::multiple($filter);

            return $definition->filter($property->getName(), $filter->type ?? 'entity', $filter->label, $options);
        }
        if (null !== $filter->path) {
            throw $fail($property, '"path" of #[Filter] is only for an association to one entity.');
        }

        $type = $property->getType();
        $name = $type instanceof \ReflectionNamedType ? $type->getName() : null;
        $column = $property->getAttributes(Column::class)[0] ?? null;
        $columnType = $column?->getArguments()['type'] ?? null;
        $options = [];

        $inferred = match (true) {
            null !== $filter->type => $filter->type,
            'bool' === $name => 'boolean',
            'int' === $name, 'float' === $name, \in_array($columnType, [Types::DECIMAL, Types::FLOAT, Types::INTEGER, Types::SMALLINT, Types::BIGINT], true) => 'number_range',
            null !== $name && is_a($name, \DateTimeInterface::class, true) => 'date_range',
            null !== $name && is_a($name, \BackedEnum::class, true) => 'choice',
            'string' === $name => 'text',
            default => throw $fail($property, 'no filter type fits this property: give one with #[Filter(type: ...)].'),
        };
        if ('date_range' === $inferred) {
            // A date column holds no time; anything else (datetime by default) does
            $options['datetime'] = !\in_array($columnType, [Types::DATE_MUTABLE, Types::DATE_IMMUTABLE], true);
        }
        if ('choice' === $inferred && null !== $name) {
            $options['enum'] = $name;
        }
        if ($filter->multiple && \in_array($inferred, self::SINGLE_VALUE_TYPES, true)) {
            throw $fail($property, \sprintf('"multiple" of #[Filter] is for a choice or an association, not a "%s" filter.', $inferred));
        }

        return $definition->filter($property->getName(), $inferred, $filter->label, $options + self::multiple($filter));
    }

    /**
     * @return array{multiple?: true} the option only when asked, so that the other filters keep their options
     */
    private static function multiple(Filter $filter): array
    {
        return $filter->multiple ? ['multiple' => true] : [];
    }

    /**
     * Properties of the class and of its parents (a mapped superclass may declare them).
     *
     * @param \ReflectionClass<object> $class
     *
     * @return list<\ReflectionProperty>
     */
    public static function properties(\ReflectionClass $class): array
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
     * Makes the container rebuild in debug when the class or a parent changes. The resource that
     * getReflectionClass() adds signs only the public and protected members, and the attributes
     * read here sit on private properties: without the files, a new #[Filter] or #[Sensitive]
     * would wait for a cache:clear.
     *
     * @param \ReflectionClass<*> $class
     */
    public static function track(ContainerBuilder $container, \ReflectionClass $class): void
    {
        for ($current = $class; false !== $current; $current = $current->getParentClass()) {
            $file = $current->getFileName();
            if (false !== $file) {
                $container->addResource(new FileResource($file));
            }
        }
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

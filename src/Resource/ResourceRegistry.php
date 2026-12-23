<?php

declare(strict_types=1);

namespace CrudKit\Bundle\Resource;

/**
 * Definitions of every resource, compiled into the container by ResourcePass.
 */
final class ResourceRegistry
{
    /** @var array<string, ResourceDefinition> */
    private array $built = [];

    /**
     * @param array<string, array<string, mixed>> $definitions name => ResourceDefinition::toArray()
     * @param list<string>                        $files       source files, for the routing cache
     */
    public function __construct(
        private readonly array $definitions = [],
        private readonly array $files = [],
    ) {
    }

    public function has(string $name): bool
    {
        return isset($this->definitions[$name]);
    }

    /**
     * Names come from code (routes, widgets, configuration): an unknown one is a programming error.
     *
     * @throws \InvalidArgumentException when no resource has this name
     */
    public function get(string $name): ResourceDefinition
    {
        if (isset($this->built[$name])) {
            return $this->built[$name];
        }

        $data = $this->definitions[$name] ?? throw new \InvalidArgumentException(
            \sprintf('No resource is named "%s". Known: %s.', $name, implode(', ', array_keys($this->definitions))),
        );

        return $this->built[$name] = ResourceDefinition::fromArray($data);
    }

    /**
     * The resource of an entity class: the first one by name when several share it.
     */
    public function forEntity(string $class): ?ResourceDefinition
    {
        foreach ($this->definitions as $name => $data) {
            if (($data['entityClass'] ?? null) === $class) {
                return $this->get($name);
            }
        }

        return null;
    }

    /**
     * @return list<string>
     */
    public function names(): array
    {
        return array_keys($this->definitions);
    }

    /**
     * @return list<string>
     */
    public function files(): array
    {
        return $this->files;
    }
}

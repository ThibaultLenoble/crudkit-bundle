<?php

declare(strict_types=1);

namespace Tlenoble\CoreBundle\Resource;

use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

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
     * @throws NotFoundHttpException when no resource has this name
     */
    public function get(string $name): ResourceDefinition
    {
        if (isset($this->built[$name])) {
            return $this->built[$name];
        }

        $data = $this->definitions[$name] ?? throw new NotFoundHttpException(\sprintf('No resource named "%s".', $name));

        return $this->built[$name] = ResourceDefinition::fromArray($data);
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

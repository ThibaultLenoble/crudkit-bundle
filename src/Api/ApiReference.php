<?php

declare(strict_types=1);

namespace Tlenoble\CoreBundle\Api;

use Tlenoble\CoreBundle\Resource\ResourceDefinition;
use Tlenoble\CoreBundle\Resource\ResourceRegistry;

/**
 * The OpenAPI document of the caller (OpenApiFactory: only what they may use), turned into
 * what the documentation page shows: per resource its fields and its operations.
 *
 * @phpstan-type Parameter array{name: string, in: string, required: bool, type: string}
 * @phpstan-type Operation array{method: string, path: string, summary: string, parameters: list<Parameter>, body: bool, responses: list<array{status: string, description: string}>}
 * @phpstan-type FieldRow array{name: string, type: string, list: bool, item: bool, writable: bool}
 * @phpstan-type ResourceDoc array{definition: ResourceDefinition, fields: list<FieldRow>, operations: list<Operation>}
 */
final readonly class ApiReference
{
    public function __construct(
        private OpenApiFactory $openApi,
        private ResourceRegistry $registry,
    ) {
    }

    /**
     * @return list<ResourceDoc>
     */
    public function resources(): array
    {
        $document = $this->openApi->create();
        $schemas = self::map(self::map($document['components'] ?? null)['schemas'] ?? null);

        $operations = [];
        foreach (self::map($document['paths'] ?? null) as $path => $methods) {
            foreach (self::map($methods) as $method => $spec) {
                $spec = self::map($spec);
                $tag = self::list($spec['tags'] ?? null)[0] ?? null;
                if (!\is_string($tag)) {
                    continue;
                }
                $operations[$tag][] = self::operation((string) $path, (string) $method, $spec);
            }
        }

        $resources = [];
        foreach ($operations as $name => $list) {
            $definition = $this->registry->get($name);
            $resources[] = [
                'definition' => $definition,
                'fields' => self::fields($schemas, $name),
                'operations' => $list,
            ];
        }

        return $resources;
    }

    /**
     * @param array<array-key, mixed> $spec
     *
     * @return Operation
     */
    private static function operation(string $path, string $method, array $spec): array
    {
        $parameters = [];
        foreach (self::list($spec['parameters'] ?? null) as $parameter) {
            $parameter = self::map($parameter);
            $parameters[] = [
                'name' => self::string($parameter['name'] ?? null),
                'in' => self::string($parameter['in'] ?? null),
                'required' => true === ($parameter['required'] ?? false),
                'type' => self::type(self::map($parameter['schema'] ?? null)),
            ];
        }

        $responses = [];
        foreach (self::map($spec['responses'] ?? null) as $status => $response) {
            $responses[] = ['status' => (string) $status, 'description' => self::string(self::map($response)['description'] ?? null)];
        }

        return [
            'method' => $method,
            'path' => $path,
            'summary' => self::string($spec['summary'] ?? null),
            'parameters' => $parameters,
            'body' => isset($spec['requestBody']),
            'responses' => $responses,
        ];
    }

    /**
     * Fields of the item, the list rows and the input of a resource, in one table.
     *
     * @param array<array-key, mixed> $schemas
     *
     * @return list<FieldRow>
     */
    private static function fields(array $schemas, string $resource): array
    {
        $base = str_replace(' ', '', ucwords(str_replace(['_', '-'], ' ', $resource)));
        $parts = [];
        foreach (['item' => 'Item', 'list' => 'Row', 'writable' => 'Input'] as $part => $suffix) {
            $parts[$part] = self::map(self::map($schemas[$base . $suffix] ?? null)['properties'] ?? null);
        }

        $rows = [];
        foreach ($parts as $part => $properties) {
            foreach ($properties as $name => $schema) {
                $name = (string) $name;
                $rows[$name] ??= ['name' => $name, 'type' => self::type(self::map($schema)), 'list' => false, 'item' => false, 'writable' => false];
                $rows[$name][$part] = true;
            }
        }

        return array_values($rows);
    }

    /**
     * "string (date-time)", "integer | null", "asc, desc"...
     *
     * @param array<array-key, mixed> $schema
     */
    private static function type(array $schema): string
    {
        $enum = array_filter(self::list($schema['enum'] ?? null), is_string(...));
        if ([] !== $enum) {
            return implode(', ', $enum);
        }

        $type = $schema['type'] ?? null;
        $type = \is_array($type) ? implode(' | ', array_filter($type, is_string(...))) : self::string($type);
        $format = self::string($schema['format'] ?? null);

        return '' === $format ? ('' === $type ? 'any' : $type) : $type . ' (' . $format . ')';
    }

    /**
     * @return array<array-key, mixed>
     */
    private static function map(mixed $value): array
    {
        return \is_array($value) ? $value : [];
    }

    /**
     * @return list<mixed>
     */
    private static function list(mixed $value): array
    {
        return \is_array($value) ? array_values($value) : [];
    }

    private static function string(mixed $value): string
    {
        return \is_string($value) ? $value : '';
    }
}

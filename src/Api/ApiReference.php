<?php

declare(strict_types=1);

namespace CrudKit\Bundle\Api;

use CrudKit\Bundle\Resource\ResourceDefinition;
use CrudKit\Bundle\Resource\ResourceRegistry;

/**
 * The OpenAPI document of the caller (OpenApiFactory: only what they may use), turned into
 * what the documentation page shows: per resource its operations, each with the JSON schema
 * of its body and of its responses (references resolved), as Swagger UI shows them.
 *
 * A schema node is what the page prints as JSON: an object (its properties), an array (its
 * items) or a value (its type, "string (date-time)", "asc, desc"...).
 *
 * @phpstan-type Node array{kind: 'object'|'array'|'value', type: string, properties: array<string, mixed>, items: mixed}
 * @phpstan-type Parameter array{name: string, in: string, required: bool, type: string}
 * @phpstan-type Response array{status: string, description: string, schema: ?Node}
 * @phpstan-type Operation array{method: string, path: string, summary: string, parameters: list<Parameter>, body: ?Node, responses: list<Response>}
 * @phpstan-type ResourceDoc array{definition: ResourceDefinition, operations: list<Operation>}
 */
final class ApiReference
{
    public function __construct(
        private readonly OpenApiFactory $openApi,
        private readonly ResourceRegistry $registry,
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
                // The page shows the resources; the calls of the core are in the document only
                if (!\is_string($tag) || !$this->registry->has($tag)) {
                    continue;
                }
                $operations[$tag][] = self::operation((string) $path, (string) $method, $spec, $schemas);
            }
        }

        $resources = [];
        foreach ($operations as $name => $list) {
            $definition = $this->registry->get($name);
            $resources[] = ['definition' => $definition, 'operations' => $list];
        }

        return $resources;
    }

    /**
     * @param array<array-key, mixed> $spec
     * @param array<array-key, mixed> $schemas
     *
     * @return Operation
     */
    private static function operation(string $path, string $method, array $spec, array $schemas): array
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
            $response = self::map($response);
            $responses[] = [
                'status' => (string) $status,
                'description' => self::string($response['description'] ?? null),
                'schema' => self::contentSchema($response, $schemas),
            ];
        }

        return [
            'method' => $method,
            'path' => $path,
            'summary' => self::string($spec['summary'] ?? null),
            'parameters' => $parameters,
            'body' => self::contentSchema(self::map($spec['requestBody'] ?? null), $schemas),
            'responses' => $responses,
        ];
    }

    /**
     * Schema of the first content type of a body or a response, null without content.
     *
     * @param array<array-key, mixed> $part
     * @param array<array-key, mixed> $schemas
     *
     * @return Node|null
     */
    private static function contentSchema(array $part, array $schemas): ?array
    {
        $content = self::map($part['content'] ?? null);
        $first = reset($content);
        if (false === $first) {
            return null;
        }

        return self::node(self::map(self::map($first)['schema'] ?? null), $schemas, 0);
    }

    /**
     * @param array<array-key, mixed> $schema
     * @param array<array-key, mixed> $schemas
     *
     * @return Node
     */
    private static function node(array $schema, array $schemas, int $depth): array
    {
        $ref = self::string($schema['$ref'] ?? null);
        // Local references only, and a bounded depth: the document is ours, but stay safe
        if (str_starts_with($ref, '#/components/schemas/') && $depth < 8) {
            $schema = self::map($schemas[substr($ref, \strlen('#/components/schemas/'))] ?? null);
        }

        $type = $schema['type'] ?? null;
        if ('object' === $type || isset($schema['properties'])) {
            $properties = [];
            foreach (self::map($schema['properties'] ?? null) as $name => $property) {
                $properties[(string) $name] = self::node(self::map($property), $schemas, $depth + 1);
            }

            return ['kind' => 'object', 'type' => 'object', 'properties' => $properties, 'items' => null];
        }
        if ('array' === $type) {
            return ['kind' => 'array', 'type' => 'array', 'properties' => [], 'items' => self::node(self::map($schema['items'] ?? null), $schemas, $depth + 1)];
        }

        return ['kind' => 'value', 'type' => self::type($schema), 'properties' => [], 'items' => null];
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

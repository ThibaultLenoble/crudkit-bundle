<?php

declare(strict_types=1);

namespace CrudKit\Bundle\Api;

use CrudKit\Bundle\Form\Ui\FormSections;
use CrudKit\Bundle\Resource\Action;
use CrudKit\Bundle\Resource\Autocompleter;
use CrudKit\Bundle\Resource\AutocompleteSources;
use CrudKit\Bundle\Resource\Field;
use CrudKit\Bundle\Resource\Filter\FilterTypes;
use CrudKit\Bundle\Resource\ResourceDefinition;
use CrudKit\Bundle\Resource\ResourceRegistry;
use CrudKit\Bundle\Resource\ResourceSubject;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Mapping\ClassMetadata;
use Doctrine\Persistence\ManagerRegistry;
use Symfony\Component\Form\FormFactoryInterface;
use Symfony\Component\Form\FormTypeInterface;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;

/**
 * OpenAPI 3.1 description of the API, built for the caller: a resource or an operation the
 * caller may not use is left out, so the document reveals nothing beyond their rights.
 */
final class OpenApiFactory
{
    /** Doctrine type => JSON schema */
    private const array TYPES = [
        'integer' => ['type' => 'integer'],
        'smallint' => ['type' => 'integer'],
        'bigint' => ['type' => 'string', 'format' => 'int64'],
        'boolean' => ['type' => 'boolean'],
        'float' => ['type' => 'number'],
        'decimal' => ['type' => 'string', 'format' => 'decimal'],
        'datetime_immutable' => ['type' => 'string', 'format' => 'date-time'],
        'datetime' => ['type' => 'string', 'format' => 'date-time'],
        'date_immutable' => ['type' => 'string', 'format' => 'date'],
        'date' => ['type' => 'string', 'format' => 'date'],
        'uuid' => ['type' => 'string', 'format' => 'uuid'],
        'json' => ['type' => ['array', 'object', 'null']],
    ];

    private const array PROBLEM = ['$ref' => '#/components/schemas/Problem'];

    public function __construct(
        private readonly ResourceRegistry $registry,
        private readonly AuthorizationCheckerInterface $authorizationChecker,
        private readonly UrlGeneratorInterface $urlGenerator,
        private readonly ManagerRegistry $doctrine,
        private readonly FormFactoryInterface $formFactory,
        private readonly FilterTypes $filterTypes,
        private readonly AutocompleteSources $autocompleteSources,
        private readonly CoreApiPaths $corePaths,
    ) {
    }

    /**
     * @return array<string, mixed>
     */
    public function create(): array
    {
        $paths = [];
        $schemas = ['Problem' => [
            'type' => 'object',
            'properties' => [
                'type' => ['type' => 'string'],
                'title' => ['type' => 'string'],
                'status' => ['type' => 'integer'],
                'violations' => ['type' => 'array', 'items' => [
                    'type' => 'object',
                    'properties' => ['field' => ['type' => 'string'], 'message' => ['type' => 'string']],
                ]],
            ],
        ]];

        foreach ($this->registry->names() as $resource) {
            $definition = $this->registry->get($resource);
            if (!$definition->hasApi()) {
                continue;
            }

            $operations = $this->operations($definition);
            if ([] === $operations) {
                continue;
            }

            $name = $definition->getName();
            $metadata = $this->metadata($definition);
            $schemas[self::schemaName($name, 'Item')] = self::schema($metadata, $definition->getShowFields());
            $schemas[self::schemaName($name, 'Row')] = self::schema($metadata, $definition->getListFields());
            if (isset($operations[Action::New->value]) || isset($operations[Action::Edit->value])) {
                $schemas[self::schemaName($name, 'Input')] = $this->input($definition, $metadata);
            }

            foreach ($operations as $action => $operation) {
                $route = $definition->apiRouteName(Action::from($action));
                // The id requirement rejects "{id}": generate with a valid id, then put the placeholder back
                $path = \in_array($action, ['index', 'new'], true)
                    ? $this->urlGenerator->generate($route)
                    : substr($this->urlGenerator->generate($route, ['id' => '1']), 0, -1) . '{id}';
                $paths[$path][$operation['method']] = $operation['spec'];
            }

            $bulk = $this->bulk($definition);
            if (null !== $bulk) {
                $paths[$this->urlGenerator->generate($definition->apiBulkRouteName())]['post'] = $bulk;
            }

            // Searchable associations: for whoever may list, create or edit the resource
            if ($this->autocompleteSources->mayUse($definition)) {
                foreach (array_keys($definition->getAutocompletes()) as $property) {
                    $paths[$this->urlGenerator->generate('core_api_autocomplete', ['resource' => $name, 'property' => $property])]['get'] = self::autocomplete($name, $property);
                }
            }
        }

        return [
            'openapi' => '3.1.0',
            'info' => ['title' => 'API', 'version' => '1'],
            'security' => [['bearer' => []]],
            'paths' => [...$paths, ...$this->corePaths->create()],
            'components' => [
                'securitySchemes' => ['bearer' => ['type' => 'http', 'scheme' => 'bearer']],
                'schemas' => $schemas,
            ],
        ];
    }

    /**
     * The bulk actions the caller may run, null for none.
     *
     * @return array<string, mixed>|null
     */
    private function bulk(ResourceDefinition $definition): ?array
    {
        $names = [];
        foreach ($definition->getBulkActions() as $name => $bulk) {
            if ($this->authorizationChecker->isGranted($bulk['requires']->attribute(), ResourceSubject::anyItem($definition))) {
                $names[] = $name;
            }
        }
        if ([] === $names) {
            return null;
        }

        $properties = [
            'action' => ['type' => 'string', 'enum' => $names],
            'ids' => ['type' => 'array', 'items' => ['type' => 'string'], 'maxItems' => ResourceDefinition::MAX_PER_PAGE],
        ];
        if (\in_array('edit', $names, true)) {
            $metadata = $this->metadata($definition);
            $values = [];
            foreach ($definition->getBulkEditFields() as $field) {
                $values[$field] = self::type($metadata, $field);
            }
            $properties['values'] = ['type' => 'object', 'description' => 'Fields to change, for "edit"', 'properties' => $values, 'additionalProperties' => false];
        }
        $problem = ['content' => ['application/problem+json' => ['schema' => self::PROBLEM]]];

        return [
            'tags' => [$definition->getName()],
            'summary' => 'Run an action on many ' . $definition->getName() . ' items, all or none',
            'requestBody' => ['required' => true, 'content' => ['application/json' => ['schema' => [
                'type' => 'object',
                'properties' => $properties,
                'required' => ['action', 'ids'],
            ]]]],
            'responses' => [
                '200' => ['description' => 'Done', 'content' => ['application/json' => ['schema' => ['type' => 'object', 'properties' => ['count' => ['type' => 'integer']]]]]],
                '403' => ['description' => 'Forbidden for one of the items'] + $problem,
                '422' => ['description' => 'Invalid'] + $problem,
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private static function autocomplete(string $resource, string $property): array
    {
        $item = ['type' => 'object', 'properties' => ['id' => ['type' => 'string'], 'label' => ['type' => 'string']], 'required' => ['id', 'label']];

        return [
            'tags' => [$resource],
            'summary' => 'Find the ' . $property . ' of a ' . $resource . ' by its label',
            'parameters' => [['name' => 'q', 'in' => 'query', 'schema' => ['type' => 'string', 'maxLength' => Autocompleter::MAX_QUERY_LENGTH]]],
            'responses' => ['200' => ['description' => 'At most ' . Autocompleter::MAX_RESULTS . ' items, by label', 'content' => ['application/json' => ['schema' => [
                'type' => 'object',
                'properties' => ['items' => ['type' => 'array', 'items' => $item], 'more' => ['type' => 'boolean', 'description' => 'Other items match too']],
            ]]]]],
        ];
    }

    /**
     * @return array<string, array{method: string, spec: array<string, mixed>}>
     */
    private function operations(ResourceDefinition $definition): array
    {
        $name = $definition->getName();
        $item = ['$ref' => '#/components/schemas/' . self::schemaName($name, 'Item')];
        $input = ['$ref' => '#/components/schemas/' . self::schemaName($name, 'Input')];
        $id = [['name' => 'id', 'in' => 'path', 'required' => true, 'schema' => ['type' => 'string']]];
        $body = ['required' => true, 'content' => ['application/json' => ['schema' => $input]]];
        $json = static fn (array $schema): array => ['content' => ['application/json' => ['schema' => $schema]]];
        $problem = ['content' => ['application/problem+json' => ['schema' => self::PROBLEM]]];
        $errors = [
            '401' => ['description' => 'Missing or invalid token'] + $problem,
            '403' => ['description' => 'Forbidden'] + $problem,
            '429' => ['description' => 'Too many requests'] + $problem,
        ];
        $sortable = $definition->getSortablePaths();
        $filters = [];
        foreach ($definition->getFilters() as $filter) {
            foreach ($this->filterTypes->get($filter->type)->openApi($filter) as $suffix => $schema) {
                $array = str_ends_with($suffix, '[]');
                $parameter = ['name' => 'f[' . $filter->key() . ']' . $suffix, 'in' => 'query', 'schema' => $array ? ['type' => 'array', 'items' => $schema] : $schema];
                $filters[] = $array ? $parameter + ['style' => 'form', 'explode' => true] : $parameter;
            }
        }

        $all = [
            'index' => ['get', [
                'summary' => 'List ' . $name,
                'parameters' => [
                    ['name' => 'page', 'in' => 'query', 'schema' => ['type' => 'integer', 'minimum' => 1]],
                    ['name' => 'perPage', 'in' => 'query', 'schema' => ['type' => 'integer', 'enum' => $definition->getPerPageChoices(), 'default' => $definition->getPerPage()]],
                    ['name' => 'q', 'in' => 'query', 'schema' => ['type' => 'string', 'maxLength' => 100]],
                    ['name' => 'sort', 'in' => 'query', 'schema' => ['type' => 'string', 'enum' => $sortable]],
                    ['name' => 'direction', 'in' => 'query', 'schema' => ['type' => 'string', 'enum' => ['asc', 'desc']]],
                    ...$filters,
                ],
                'responses' => ['200' => ['description' => 'One page'] + $json([
                    'type' => 'object',
                    'properties' => [
                        'items' => ['type' => 'array', 'items' => ['$ref' => '#/components/schemas/' . self::schemaName($name, 'Row')]],
                        'total' => ['type' => 'integer'], 'page' => ['type' => 'integer'], 'perPage' => ['type' => 'integer'], 'pageCount' => ['type' => 'integer'],
                    ],
                ])] + $errors,
            ]],
            'new' => ['post', [
                'summary' => 'Create a ' . $name,
                'requestBody' => $body,
                'responses' => ['201' => ['description' => 'Created'] + $json($item), '422' => ['description' => 'Invalid'] + $problem] + $errors,
            ]],
            'show' => ['get', [
                'summary' => 'Read a ' . $name,
                'parameters' => $id,
                'responses' => ['200' => ['description' => 'The item'] + $json($item), '404' => ['description' => 'Not found'] + $problem] + $errors,
            ]],
            'edit' => ['patch', [
                'summary' => 'Update a ' . $name . ' (missing fields are kept)',
                'parameters' => $id,
                'requestBody' => $body,
                'responses' => [
                    '200' => ['description' => 'Updated'] + $json($item),
                    '404' => ['description' => 'Not found'] + $problem,
                    '422' => ['description' => 'Invalid'] + $problem,
                ] + $errors,
            ]],
            'delete' => ['delete', [
                'summary' => 'Delete a ' . $name,
                'parameters' => $id,
                'responses' => ['204' => ['description' => 'Deleted'], '404' => ['description' => 'Not found'] + $problem] + $errors,
            ]],
        ];

        $operations = [];
        foreach ($all as $action => [$method, $spec]) {
            $action = Action::from($action);
            // Same voter as the call itself, at the resource level
            $subject = $action->needsSubject() ? ResourceSubject::anyItem($definition) : new ResourceSubject($definition);
            if ($definition->hasAction($action) && $this->authorizationChecker->isGranted($action->attribute(), $subject)) {
                $operations[$action->value] = ['method' => $method, 'spec' => ['tags' => [$name], ...$spec]];
            }
        }

        return $operations;
    }

    /**
     * @param ClassMetadata<object> $metadata
     * @param list<Field>           $fields
     *
     * @return array<string, mixed>
     */
    private static function schema(ClassMetadata $metadata, array $fields): array
    {
        $properties = ['id' => ['type' => 'string']];
        foreach ($fields as $field) {
            $properties[$field->alias()] = null === $field->association() ? self::type($metadata, $field->property()) : ['type' => ['string', 'null']];
        }

        return ['type' => 'object', 'properties' => $properties];
    }

    /**
     * @param ClassMetadata<object> $metadata
     *
     * @return array<string, mixed>
     */
    private function input(ResourceDefinition $definition, ClassMetadata $metadata): array
    {
        $formType = $definition->getFormType();
        $properties = [];
        if (null !== $formType && is_a($formType, FormTypeInterface::class, true)) {
            $form = $this->formFactory->createNamed('', $formType, null, ['csrf_protection' => false]);
            foreach (array_keys(FormSections::fields($form)) as $name) {
                $properties[$name] = self::type($metadata, $name);
            }
        }

        return ['type' => 'object', 'properties' => $properties, 'additionalProperties' => false];
    }

    /**
     * @param ClassMetadata<object> $metadata
     *
     * @return array<string, mixed>
     */
    private static function type(ClassMetadata $metadata, string $property): array
    {
        if (!$metadata->hasField($property)) {
            return $metadata->hasAssociation($property) ? ['type' => 'string', 'description' => 'Identifier'] : [];
        }

        $type = $metadata->getTypeOfField($property);

        return null === $type ? ['type' => 'string'] : self::TYPES[$type] ?? ['type' => 'string'];
    }

    /**
     * @return ClassMetadata<object>
     */
    private function metadata(ResourceDefinition $definition): ClassMetadata
    {
        $entityManager = $this->doctrine->getManagerForClass($definition->getEntityClass());
        if (!$entityManager instanceof EntityManagerInterface) {
            throw new \LogicException(\sprintf('%s is not a Doctrine ORM entity.', $definition->getEntityClass()));
        }

        return $entityManager->getClassMetadata($definition->getEntityClass());
    }

    private static function schemaName(string $resource, string $suffix): string
    {
        return str_replace(' ', '', ucwords(str_replace(['_', '-'], ' ', $resource))) . $suffix;
    }
}

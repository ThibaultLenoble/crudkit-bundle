<?php

declare(strict_types=1);

namespace CrudKit\Bundle\Maker\Generator;

use CrudKit\Bundle\Maker\FieldSpec;
use CrudKit\Bundle\Maker\GeneratedFile;
use CrudKit\Bundle\Maker\ResourceBlueprint;
use CrudKit\Bundle\Maker\ResourceFileGeneratorInterface;
use CrudKit\Bundle\Maker\SkeletonRenderer;

final readonly class DefinitionGenerator implements ResourceFileGeneratorInterface
{
    public function __construct(
        private SkeletonRenderer $renderer,
    ) {
    }

    public function name(): string
    {
        return 'resource';
    }

    public function generate(ResourceBlueprint $blueprint): array
    {
        $list = [];
        foreach ($blueprint->fields as $field) {
            if ($field->isListed()) {
                $list[] = ['path' => $field->path()];
            }
        }

        return [new GeneratedFile('src/Resource/' . $blueprint->class . 'Resource.php', $this->renderer->render('resource', [
            'namespace' => $blueprint->namespace,
            'class' => $blueprint->class,
            'name' => $blueprint->name(),
            'list' => $list,
            // The detail shows every field, long texts included
            'show' => array_map(static fn (FieldSpec $field): string => $field->path(), $blueprint->fields),
            // Sort and search: #[Sortable] and #[Searchable] on the entity
            'api' => $blueprint->api,
        ]))];
    }
}

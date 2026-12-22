<?php

declare(strict_types=1);

namespace Tlenoble\CoreBundle\Maker\Generator;

use Tlenoble\CoreBundle\Maker\FieldSpec;
use Tlenoble\CoreBundle\Maker\GeneratedFile;
use Tlenoble\CoreBundle\Maker\ResourceBlueprint;
use Tlenoble\CoreBundle\Maker\ResourceFileGeneratorInterface;
use Tlenoble\CoreBundle\Maker\SkeletonRenderer;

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
                $list[] = ['path' => $field->path(), 'sortable' => \in_array($field->name, $blueprint->sortable, true)];
            }
        }

        return [new GeneratedFile('src/Resource/' . $blueprint->class . 'Resource.php', $this->renderer->render('resource', [
            'namespace' => $blueprint->namespace,
            'class' => $blueprint->class,
            'name' => $blueprint->name(),
            'list' => $list,
            // The detail shows every field, long texts included
            'show' => array_map(static fn (FieldSpec $field): string => $field->path(), $blueprint->fields),
            'search' => $blueprint->search,
            'sortBy' => $blueprint->sortable[0] ?? null,
            'api' => $blueprint->api,
        ]))];
    }
}

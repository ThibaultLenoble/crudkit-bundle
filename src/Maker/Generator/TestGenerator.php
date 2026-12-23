<?php

declare(strict_types=1);

namespace CrudKit\Bundle\Maker\Generator;

use CrudKit\Bundle\Maker\FieldSpec;
use CrudKit\Bundle\Maker\GeneratedFile;
use CrudKit\Bundle\Maker\ResourceBlueprint;
use CrudKit\Bundle\Maker\ResourceFileGeneratorInterface;
use CrudKit\Bundle\Maker\SkeletonRenderer;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Functional test of the resource: refused access first, then the allowed list and creation.
 */
final class TestGenerator implements ResourceFileGeneratorInterface
{
    public function __construct(
        private readonly SkeletonRenderer $renderer,
        #[Autowire(param: 'crud_kit.user_class')]
        private readonly string $userClass,
    ) {
    }

    public function name(): string
    {
        return 'test';
    }

    public function generate(ResourceBlueprint $blueprint): array
    {
        $sample = [];
        $creatable = true;
        foreach ($blueprint->fields as $field) {
            $value = self::sample($field);
            if ('relation' === $field->type && !$field->nullable) {
                // Needs an existing target: left to the application
                $creatable = false;
            }
            if (null !== $value) {
                $sample[$field->name] = $value;
            }
        }

        $parts = explode('\\', $this->userClass);

        return [new GeneratedFile('tests/Functional/' . $blueprint->class . 'ResourceTest.php', $this->renderer->render('test', [
            'namespace' => $blueprint->namespace,
            'class' => $blueprint->class,
            'name' => $blueprint->name(),
            'formName' => $blueprint->name(),
            'userClass' => $this->userClass,
            'userShortClass' => end($parts),
            'creatable' => $creatable,
            'sample' => $sample,
        ]))];
    }

    private static function sample(FieldSpec $field): ?string
    {
        return match ($field->type) {
            'string' => mb_substr('Sample ' . $field->label(), 0, $field->length),
            'email' => 'sample@example.com',
            'text' => 'Sample text',
            'integer' => '1',
            'decimal' => '1.50',
            'date' => '2026-01-15',
            'datetime' => '2026-01-15T10:00',
            default => null,
        };
    }
}

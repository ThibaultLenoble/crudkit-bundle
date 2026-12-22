<?php

declare(strict_types=1);

namespace Tlenoble\CoreBundle\Maker\Generator;

use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Tlenoble\CoreBundle\Maker\FieldSpec;
use Tlenoble\CoreBundle\Maker\GeneratedFile;
use Tlenoble\CoreBundle\Maker\ResourceBlueprint;
use Tlenoble\CoreBundle\Maker\ResourceFileGeneratorInterface;
use Tlenoble\CoreBundle\Maker\SkeletonRenderer;

/**
 * Functional test of the resource: refused access first, then the allowed list and creation.
 */
final readonly class TestGenerator implements ResourceFileGeneratorInterface
{
    public function __construct(
        private SkeletonRenderer $renderer,
        #[Autowire(param: 'tlenoble_core.user_class')]
        private string $userClass,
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

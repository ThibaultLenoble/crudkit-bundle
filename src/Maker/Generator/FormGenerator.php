<?php

declare(strict_types=1);

namespace Tlenoble\CoreBundle\Maker\Generator;

use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Tlenoble\CoreBundle\Form\Resource\AutocompleteType;
use Tlenoble\CoreBundle\Maker\FieldSpec;
use Tlenoble\CoreBundle\Maker\GeneratedFile;
use Tlenoble\CoreBundle\Maker\ResourceBlueprint;
use Tlenoble\CoreBundle\Maker\ResourceFileGeneratorInterface;
use Tlenoble\CoreBundle\Maker\SkeletonRenderer;

final readonly class FormGenerator implements ResourceFileGeneratorInterface
{
    private const array TYPES = [
        'string' => 'TextType',
        'email' => 'EmailType',
        'text' => 'TextareaType',
        'integer' => 'IntegerType',
        'decimal' => 'NumberType',
        'boolean' => 'CheckboxType',
        'date' => 'DateType',
        'datetime' => 'DateTimeType',
        'relation' => 'AutocompleteType',
    ];

    public function __construct(
        private SkeletonRenderer $renderer,
    ) {
    }

    public function name(): string
    {
        return 'form';
    }

    public function generate(ResourceBlueprint $blueprint): array
    {
        $uses = [
            $blueprint->fqcn('Entity'),
            AbstractType::class,
            FormBuilderInterface::class,
            OptionsResolver::class,
        ];
        $fields = [];
        foreach ($blueprint->fields as $field) {
            $type = self::TYPES[$field->type] ?? throw new \LogicException(\sprintf('Unknown type "%s".', $field->type));
            $uses[] = 'AutocompleteType' === $type ? AutocompleteType::class : 'Symfony\Component\Form\Extension\Core\Type\\' . $type;
            $fields[] = ['name' => $field->name, 'type' => $type, 'options' => implode(', ', self::options($field))];
        }

        $uses = array_values(array_unique($uses));
        sort($uses);

        return [new GeneratedFile('src/Form/' . $blueprint->class . 'Type.php', $this->renderer->render('form', [
            'namespace' => $blueprint->namespace,
            'class' => $blueprint->class,
            'uses' => $uses,
            'fields' => $fields,
        ]))];
    }

    /**
     * @return list<string>
     */
    private static function options(FieldSpec $field): array
    {
        $options = match ($field->type) {
            // An empty text field gives '' (refused by NotBlank), never null into a string setter
            'string', 'email', 'text' => $field->nullable ? [] : ["'empty_data' => ''"],
            'decimal' => ["'input' => 'string'", "'scale' => 2"],
            'date', 'datetime' => ["'widget' => 'single_text'", "'input' => 'datetime_immutable'"],
            // Found by its label as one types: #[Autocomplete] or #[Filter] on the entity
            default => [],
        };

        if ($field->nullable || 'boolean' === $field->type) {
            $options[] = "'required' => false";
        }
        // Short values share a line on wide screens
        if (\in_array($field->type, ['email', 'integer', 'decimal', 'date', 'datetime', 'relation', 'boolean'], true)) {
            $options[] = "'width' => 'half'";
        }

        return $options;
    }
}

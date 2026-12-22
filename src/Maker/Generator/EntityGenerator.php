<?php

declare(strict_types=1);

namespace Tlenoble\CoreBundle\Maker\Generator;

use Doctrine\DBAL\Types\Types;
use Symfony\Bridge\Doctrine\Types\UuidType;
use Symfony\Component\Uid\Uuid;
use Tlenoble\CoreBundle\Maker\FieldSpec;
use Tlenoble\CoreBundle\Maker\GeneratedFile;
use Tlenoble\CoreBundle\Maker\ResourceBlueprint;
use Tlenoble\CoreBundle\Maker\ResourceFileGeneratorInterface;
use Tlenoble\CoreBundle\Maker\SkeletonRenderer;
use Tlenoble\CoreBundle\Resource\Attribute\Autocomplete;
use Tlenoble\CoreBundle\Resource\Attribute\Filter;
use Tlenoble\CoreBundle\Resource\Attribute\Searchable;
use Tlenoble\CoreBundle\Resource\Attribute\Sortable;

/**
 * Doctrine entity: UUID v7 id, validation constraints, #[Sortable], #[Searchable] and #[Filter]
 * on the sorted, searched and filtered fields (the first sorted one is the default sort), an
 * index on each; a relation is searchable by its label (#[Autocomplete] or its filter). Required numbers, dates and relations are nullable in PHP (an empty form field gives
 * null) and refused by NotNull, so a bad submission is a 422, never a TypeError.
 */
final readonly class EntityGenerator implements ResourceFileGeneratorInterface
{
    public function __construct(
        private SkeletonRenderer $renderer,
    ) {
    }

    public function name(): string
    {
        return 'entity';
    }

    public function generate(ResourceBlueprint $blueprint): array
    {
        $defaultSort = $blueprint->sortable[0] ?? null;
        $fields = array_map(static function (FieldSpec $field) use ($blueprint, $defaultSort): array {
            $data = self::field($field);
            if (\in_array($field->name, $blueprint->sortable, true)) {
                $data['attributes'][] = $field->name === $defaultSort ? "Sortable(default: 'asc')" : 'Sortable';
            }
            if (\in_array($field->name, $blueprint->search, true)) {
                $data['attributes'][] = 'Searchable';
            }
            // A relation is searched by its label, in its filter and its form field
            if (\in_array($field->name, $blueprint->filter, true)) {
                $data['attributes'][] = 'relation' === $field->type ? "Filter(path: '" . $field->targetLabel . "')" : 'Filter';
            } elseif ('relation' === $field->type) {
                $data['attributes'][] = "Autocomplete(label: '" . $field->targetLabel . "')";
            }

            return $data;
        }, $blueprint->fields);
        $usesTypes = array_any($blueprint->fields, static fn (FieldSpec $field): bool => \in_array($field->type, ['text', 'decimal', 'date', 'datetime'], true));
        $isConstraint = static fn (string $attribute): bool => str_starts_with($attribute, 'Assert\\');
        $usesAssert = array_any($fields, static fn (array $field): bool => array_any($field['attributes'], $isConstraint));

        $usesAutocomplete = array_any($blueprint->fields, static fn (FieldSpec $field): bool => 'relation' === $field->type && !\in_array($field->name, $blueprint->filter, true));
        $uses = array_values(array_filter([
            $usesTypes ? Types::class : null,
            'Doctrine\ORM\Mapping as ORM',
            UuidType::class,
            Uuid::class,
            $usesAssert ? 'Symfony\Component\Validator\Constraints as Assert' : null,
            [] !== $blueprint->search ? Searchable::class : null,
            $usesAutocomplete ? Autocomplete::class : null,
            [] !== $blueprint->filter ? Filter::class : null,
            [] !== $blueprint->sortable ? Sortable::class : null,
        ]));

        return [new GeneratedFile('src/Entity/' . $blueprint->class . '.php', $this->renderer->render('entity', [
            'namespace' => $blueprint->namespace,
            'class' => $blueprint->class,
            'uses' => $uses,
            'indexes' => $blueprint->indexed(),
            'fields' => $fields,
        ]))];
    }

    /**
     * @return array{name: string, attributes: list<string>, propertyType: string, default: string, getter: string, setter: string}
     */
    private static function field(FieldSpec $field): array
    {
        $nullable = $field->nullable ? ', nullable: true' : '';
        $required = !$field->nullable;

        [$column, $phpType, $default, $constraints] = match ($field->type) {
            'string' => [
                'ORM\Column(length: ' . $field->length . $nullable . ')',
                $required ? 'string' : '?string',
                $required ? "''" : 'null',
                [...$required ? ['Assert\NotBlank'] : [], 'Assert\Length(max: ' . $field->length . ')'],
            ],
            'email' => [
                'ORM\Column(length: 180' . $nullable . ')',
                $required ? 'string' : '?string',
                $required ? "''" : 'null',
                [...$required ? ['Assert\NotBlank'] : [], "Assert\Email(mode: 'strict')", 'Assert\Length(max: 180)'],
            ],
            'text' => [
                'ORM\Column(type: Types::TEXT' . $nullable . ')',
                $required ? 'string' : '?string',
                $required ? "''" : 'null',
                [...$required ? ['Assert\NotBlank'] : [], 'Assert\Length(max: 65535)'],
            ],
            'integer' => ['ORM\Column' . ($field->nullable ? '(nullable: true)' : ''), '?int', 'null', $required ? ['Assert\NotNull'] : []],
            'decimal' => [
                'ORM\Column(type: Types::DECIMAL, precision: 12, scale: 2' . $nullable . ')',
                '?string',
                'null',
                $required ? ['Assert\NotNull'] : [],
            ],
            'boolean' => ['ORM\Column', 'bool', 'false', []],
            'date' => ['ORM\Column(type: Types::DATE_IMMUTABLE' . $nullable . ')', '?\DateTimeImmutable', 'null', $required ? ['Assert\NotNull'] : []],
            'datetime' => ['ORM\Column(type: Types::DATETIME_IMMUTABLE' . $nullable . ')', '?\DateTimeImmutable', 'null', $required ? ['Assert\NotNull'] : []],
            'relation' => [
                'ORM\ManyToOne',
                '?' . $field->target,
                'null',
                $required ? ['Assert\NotNull'] : [],
            ],
            default => throw new \LogicException(\sprintf('Unknown type "%s".', $field->type)),
        };

        $attributes = [$column];
        if ('relation' === $field->type) {
            $attributes[] = 'ORM\JoinColumn(nullable: ' . ($field->nullable ? 'true' : 'false') . ')';
        }

        return [
            'name' => $field->name,
            'attributes' => [...$attributes, ...$constraints],
            'propertyType' => $phpType,
            'default' => $default,
            'getter' => ('boolean' === $field->type ? 'is' : 'get') . ucfirst($field->name),
            'setter' => 'set' . ucfirst($field->name),
        ];
    }
}

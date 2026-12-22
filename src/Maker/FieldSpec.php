<?php

declare(strict_types=1);

namespace Tlenoble\CoreBundle\Maker;

/**
 * One field of a generated resource, parsed from "name:type[:option][?]":
 * "title:string:120", "body:text?", "price:decimal", "category:relation:Category.name".
 */
final readonly class FieldSpec
{
    public const array TYPES = ['string', 'email', 'text', 'integer', 'decimal', 'boolean', 'date', 'datetime', 'relation'];

    private const string NAME_PATTERN = '/^[a-z][a-zA-Z0-9]{0,62}$/';
    private const string TARGET_PATTERN = '/^([A-Z][A-Za-z0-9]*)\.([a-z][a-zA-Z0-9]*)$/';
    private const array RESERVED = ['id', 'class', 'self', 'parent', 'static'];

    private function __construct(
        public string $name,
        public string $type,
        public bool $nullable,
        public int $length = 255,
        public ?string $target = null,
        public ?string $targetLabel = null,
    ) {
    }

    public static function parse(string $spec): self
    {
        $spec = trim($spec);
        $nullable = str_ends_with($spec, '?');
        $parts = explode(':', rtrim($spec, '?'), 3);
        [$name, $type, $option] = [$parts[0], $parts[1] ?? 'string', $parts[2] ?? null];

        if (1 !== preg_match(self::NAME_PATTERN, $name) || \in_array($name, self::RESERVED, true)) {
            throw new \InvalidArgumentException(\sprintf('Invalid field name "%s": camelCase, starting with a letter, not "id".', $name));
        }
        if (!\in_array($type, self::TYPES, true)) {
            throw new \InvalidArgumentException(\sprintf('Unknown type "%s" for "%s". Types: %s.', $type, $name, implode(', ', self::TYPES)));
        }

        if ('string' === $type) {
            $length = null === $option ? 255 : (int) $option;
            if ((string) $length !== ($option ?? '255') || $length < 1 || $length > 1000) {
                throw new \InvalidArgumentException(\sprintf('Invalid length for "%s": 1 to 1000.', $name));
            }

            return new self($name, $type, $nullable, $length);
        }

        if ('email' === $type) {
            if (null !== $option) {
                throw new \InvalidArgumentException(\sprintf('Type "email" of "%s" takes no option.', $name));
            }

            return new self($name, $type, $nullable, 180);
        }

        if ('relation' === $type) {
            if (null === $option || 1 !== preg_match(self::TARGET_PATTERN, $option, $match)) {
                throw new \InvalidArgumentException(\sprintf('Relation "%s" needs its target and label field: "%s:relation:Category.name".', $name, $name));
            }

            return new self($name, $type, $nullable, target: $match[1], targetLabel: $match[2]);
        }

        if (null !== $option) {
            throw new \InvalidArgumentException(\sprintf('Type "%s" of "%s" takes no option.', $type, $name));
        }

        // A checkbox has no "empty" state: a boolean is never nullable
        return new self($name, $type, $nullable && 'boolean' !== $type);
    }

    /**
     * Path of the field in a resource definition: the label of the target for a relation.
     */
    public function path(): string
    {
        return null === $this->targetLabel ? $this->name : $this->name . '.' . $this->targetLabel;
    }

    public function isSearchable(): bool
    {
        return \in_array($this->type, ['string', 'email', 'text'], true);
    }

    /**
     * Long texts are not filtered: a contains-search over them belongs to the search.
     */
    public function isFilterable(): bool
    {
        return 'text' !== $this->type;
    }

    public function isSortable(): bool
    {
        return !\in_array($this->type, ['text', 'relation'], true);
    }

    /**
     * Text fields are left out of lists: they are long and would bloat every row.
     */
    public function isListed(): bool
    {
        return 'text' !== $this->type;
    }

    public function label(): string
    {
        return ucfirst(strtolower(trim((string) preg_replace('/(?<!^)[A-Z]/', ' $0', $this->name))));
    }
}

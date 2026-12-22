<?php

declare(strict_types=1);

namespace Tlenoble\CoreBundle\Resource;

/**
 * A column of the list or a line of the detail page. The path is a property of the entity, or
 * one association deep ("category.name"), which the list loads with an explicit join.
 */
final readonly class Field
{
    public const string PATH_PATTERN = '/^[a-zA-Z_][a-zA-Z0-9_]*(\.[a-zA-Z_][a-zA-Z0-9_]*)?$/';

    public function __construct(
        public string $path,
        public ?string $label = null,
        public bool $sortable = false,
    ) {
        if (1 !== preg_match(self::PATH_PATTERN, $path)) {
            throw new \InvalidArgumentException(\sprintf('Invalid field path "%s": a property, or one association then a property ("category.name").', $path));
        }
    }

    public function property(): string
    {
        $dot = strpos($this->path, '.');

        return false === $dot ? $this->path : substr($this->path, 0, $dot);
    }

    public function association(): ?string
    {
        return str_contains($this->path, '.') ? $this->property() : null;
    }

    /**
     * Alias of the column in list rows: "category.name" becomes "category_name".
     */
    public function alias(): string
    {
        return str_replace('.', '_', $this->path);
    }

    /**
     * @return array{path: string, label: ?string, sortable: bool}
     */
    public function toArray(): array
    {
        return ['path' => $this->path, 'label' => $this->label, 'sortable' => $this->sortable];
    }

    /**
     * @param array{path: string, label: ?string, sortable: bool} $data
     */
    public static function fromArray(array $data): self
    {
        return new self($data['path'], $data['label'], $data['sortable']);
    }
}

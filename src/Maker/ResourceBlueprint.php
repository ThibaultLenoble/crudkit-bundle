<?php

declare(strict_types=1);

namespace CrudKit\Bundle\Maker;

/**
 * Everything the generators need to write one resource.
 */
final readonly class ResourceBlueprint
{
    private const string CLASS_PATTERN = '/^[A-Z][A-Za-z0-9]{0,39}$/';
    /** SQL keywords that would break the default table name */
    private const array RESERVED_TABLES = [
        'all', 'case', 'check', 'column', 'constraint', 'default', 'end', 'from', 'grant', 'group',
        'limit', 'offset', 'order', 'primary', 'references', 'select', 'table', 'to', 'user', 'where', 'window',
    ];
    private const string NAMESPACE_PATTERN = '/^[A-Z][A-Za-z0-9]*(\\\\[A-Z][A-Za-z0-9]*)*$/';

    /**
     * @param list<FieldSpec> $fields
     * @param list<string>    $sortable field names
     * @param list<string>    $search   field names
     * @param list<string>    $filter   field names
     */
    public function __construct(
        public string $class,
        public array $fields,
        public array $sortable = [],
        public array $search = [],
        public bool $api = false,
        public string $namespace = 'App',
        public array $filter = [],
    ) {
        if (1 !== preg_match(self::CLASS_PATTERN, $class)) {
            throw new \InvalidArgumentException(\sprintf('Invalid class name "%s": PascalCase, e.g. "Product".', $class));
        }
        if (\in_array(strtolower($class), self::RESERVED_TABLES, true)) {
            throw new \InvalidArgumentException(\sprintf('"%s" is an SQL keyword: its table could not be created. Pick another name, e.g. "Customer" rather than "User".', $class));
        }
        if (1 !== preg_match(self::NAMESPACE_PATTERN, $namespace)) {
            throw new \InvalidArgumentException(\sprintf('Invalid namespace "%s".', $namespace));
        }
        if ([] === $fields) {
            throw new \InvalidArgumentException('A resource needs at least one field.');
        }

        $byName = [];
        foreach ($fields as $field) {
            if (isset($byName[$field->name])) {
                throw new \InvalidArgumentException(\sprintf('Field "%s" is declared twice.', $field->name));
            }
            $byName[$field->name] = $field;
        }
        foreach ($sortable as $name) {
            if (true !== ($byName[$name] ?? null)?->isSortable()) {
                throw new \InvalidArgumentException(\sprintf('"%s" cannot be sorted: it must be a field that is not text or a relation.', $name));
            }
        }
        foreach ($filter as $name) {
            if (true !== ($byName[$name] ?? null)?->isFilterable()) {
                throw new \InvalidArgumentException(\sprintf('"%s" cannot be filtered: it must be a field that is not a long text.', $name));
            }
        }
        foreach ($search as $name) {
            if (true !== ($byName[$name] ?? null)?->isSearchable()) {
                throw new \InvalidArgumentException(\sprintf('"%s" cannot be searched: it must be a string or text field.', $name));
            }
        }
    }

    /**
     * Resource name, used in routes and URLs: "OrderLine" gives "order_line".
     */
    public function name(): string
    {
        return strtolower((string) preg_replace('/(?<!^)[A-Z]/', '_$0', $this->class));
    }

    public function label(): string
    {
        return ucfirst(str_replace('_', ' ', $this->name()));
    }

    public function fqcn(string $layer, string $suffix = ''): string
    {
        return $this->namespace . '\\' . $layer . '\\' . $this->class . $suffix;
    }

    /**
     * Fields that get a database index: sorted or filtered ones (Doctrine indexes the column of a
     * relation itself). A plain index does not serve a search: see "Large tables" in docs/extending.md.
     *
     * @return list<string>
     */
    public function indexed(): array
    {
        $relations = [];
        foreach ($this->fields as $field) {
            if ('relation' === $field->type) {
                $relations[] = $field->name;
            }
        }

        return array_values(array_diff(array_unique([...$this->sortable, ...$this->filter]), $relations));
    }
}

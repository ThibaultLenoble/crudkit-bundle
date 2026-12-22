<?php

declare(strict_types=1);

namespace Tlenoble\CoreBundle\Resource;

final readonly class ResourcePage
{
    /**
     * @param list<array<string, mixed>> $rows one array per item: "__id" plus one key per list field alias
     */
    public function __construct(
        public array $rows,
        public int $total,
        public int $page,
        public int $perPage,
        public string $sort,
        public string $direction,
        public string $search,
        /** @var array<string, mixed> active filters: path => value checked by its type */
        public array $filters = [],
        /** @var array<string, string|array<string>> the active filters as query string: f[...] */
        public array $filterQuery = [],
        /** Page size chosen by the caller, null for the default one */
        public ?int $chosenPerPage = null,
    ) {
    }

    /**
     * Query string of this list on its first page: sort, search and filters.
     *
     * @return array<string, string|array<string, string|array<string>>>
     */
    public function query(): array
    {
        return array_filter([
            'perPage' => null !== $this->chosenPerPage ? (string) $this->chosenPerPage : null,
            'sort' => '' !== $this->sort ? $this->sort : null,
            'direction' => '' !== $this->sort ? $this->direction : null,
            'q' => '' !== $this->search ? $this->search : null,
            'f' => [] !== $this->filterQuery ? $this->filterQuery : null,
        ], static fn (mixed $value): bool => null !== $value);
    }

    /**
     * The query of this list as hidden fields (name => value), for a form that changes one part.
     *
     * @param list<string> $without top-level parameters left out
     *
     * @return list<array{name: string, value: string}>
     */
    public function hiddenFields(array $without = []): array
    {
        $query = array_diff_key($this->query(), array_flip($without));
        $fields = [];
        foreach (explode('&', http_build_query($query)) as $pair) {
            if ('' === $pair) {
                continue;
            }
            $parts = explode('=', $pair, 2);
            $fields[] = ['name' => urldecode($parts[0] ?? ''), 'value' => urldecode($parts[1] ?? '')];
        }

        return $fields;
    }

    public function isFiltered(): bool
    {
        return '' !== $this->search || [] !== $this->filters;
    }

    public function pageCount(): int
    {
        return max(1, (int) ceil($this->total / $this->perPage));
    }

    public function hasPrevious(): bool
    {
        return $this->page > 1;
    }

    public function hasNext(): bool
    {
        return $this->page < $this->pageCount();
    }

    /**
     * Page numbers to link around the current one: $around before and after, within the pages.
     *
     * @return list<int>
     */
    public function window(int $around = 2): array
    {
        $count = $this->pageCount();
        if ($count < 1) {
            return [];
        }

        return range(max(1, $this->page - $around), min($count, $this->page + $around));
    }
}

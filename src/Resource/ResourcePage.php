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
    ) {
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
}

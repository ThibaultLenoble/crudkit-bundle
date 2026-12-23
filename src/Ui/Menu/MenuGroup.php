<?php

declare(strict_types=1);

namespace CrudKit\Bundle\Ui\Menu;

final readonly class MenuGroup
{
    /**
     * @param list<array{item: MenuItem, label: string, url: string, current: bool}> $entries
     */
    public function __construct(
        public string $name,
        public string $label,
        public array $entries,
    ) {
    }

    /**
     * Whether the current page is one of the entries: the group is shown open and marked active.
     */
    public function isActive(): bool
    {
        return array_any($this->entries, static fn (array $entry): bool => $entry['current']);
    }

    /**
     * Icon of the group in the rail: the one of its first entry.
     */
    public function icon(): string
    {
        return $this->entries[0]['item']->icon ?? 'list';
    }
}

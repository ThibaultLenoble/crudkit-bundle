<?php

declare(strict_types=1);

namespace Tlenoble\CoreBundle\Resource;

use Symfony\Component\HttpFoundation\Request;

/**
 * Page, sort and search of a list, read from the query string and bounded: the values are
 * checked again against the definition whitelist by ResourceLister.
 */
final readonly class ListQuery
{
    public const int MAX_PAGE = 10_000;
    public const int MAX_SEARCH_LENGTH = 100;

    public function __construct(
        public int $page = 1,
        public ?string $sort = null,
        public ?string $direction = null,
        public string $search = '',
    ) {
    }

    public static function fromRequest(Request $request): self
    {
        return self::fromParameters($request->query->all());
    }

    /**
     * @param array<mixed> $parameters query string values, or the ones kept by ListState
     */
    public static function fromParameters(array $parameters): self
    {
        $page = filter_var($parameters['page'] ?? null, \FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => self::MAX_PAGE]]);
        $sort = $parameters['sort'] ?? null;
        $direction = $parameters['direction'] ?? null;
        $search = $parameters['q'] ?? null;

        return new self(
            \is_int($page) ? $page : 1,
            \is_string($sort) && 1 === preg_match(Field::PATH_PATTERN, $sort) ? $sort : null,
            \in_array($direction, ['asc', 'desc'], true) ? $direction : null,
            \is_string($search) ? mb_substr(trim($search), 0, self::MAX_SEARCH_LENGTH) : '',
        );
    }

    /**
     * Query string of this list, without the default values.
     *
     * @return array<string, int|string>
     */
    public function toParameters(): array
    {
        return array_filter(
            ['page' => $this->page, 'sort' => $this->sort, 'direction' => $this->direction, 'q' => $this->search],
            static fn (int|string|null $value, string $key): bool => null !== $value && '' !== $value && ('page' !== $key || 1 !== $value),
            \ARRAY_FILTER_USE_BOTH,
        );
    }
}

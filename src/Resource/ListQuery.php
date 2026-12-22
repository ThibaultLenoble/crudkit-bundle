<?php

declare(strict_types=1);

namespace Tlenoble\CoreBundle\Resource;

use Symfony\Component\HttpFoundation\Request;

/**
 * Page, page size, sort, search and filters of a list, read from the query string and bounded: the values
 * are checked again against the definition whitelist by ResourceLister, and each filter value
 * by its filter type.
 */
final readonly class ListQuery
{
    public const int MAX_PAGE = 10_000;
    public const int MAX_SEARCH_LENGTH = 100;
    public const int MAX_FILTERS = 20;
    public const int MAX_FILTER_VALUES = 50;
    public const int MAX_FILTER_LENGTH = 100;

    public function __construct(
        public int $page = 1,
        public ?string $sort = null,
        public ?string $direction = null,
        public string $search = '',
        /** @var array<string, string|array<string>> raw filter values by path: f[path] */
        public array $filters = [],
        /** Page size asked; checked against the choices of the definition by ResourceLister */
        public ?int $perPage = null,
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
        $perPage = filter_var($parameters['perPage'] ?? null, \FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => ResourceDefinition::MAX_PER_PAGE]]);

        return new self(
            \is_int($page) ? $page : 1,
            \is_string($sort) && 1 === preg_match(Field::PATH_PATTERN, $sort) ? $sort : null,
            \in_array($direction, ['asc', 'desc'], true) ? $direction : null,
            \is_string($search) ? mb_substr(trim($search), 0, self::MAX_SEARCH_LENGTH) : '',
            self::filters($parameters['f'] ?? null),
            \is_int($perPage) ? $perPage : null,
        );
    }

    /**
     * Raw filters, bounded in shape only: a string, or one level of strings, per known-looking path.
     *
     * @return array<string, string|array<string>>
     */
    private static function filters(mixed $raw): array
    {
        if (!\is_array($raw)) {
            return [];
        }
        $text = static fn (mixed $value): ?string => \is_string($value) && '' !== trim($value) ? mb_substr(trim($value), 0, self::MAX_FILTER_LENGTH) : null;

        $filters = [];
        foreach (\array_slice($raw, 0, self::MAX_FILTERS, true) as $path => $value) {
            if (!\is_string($path) || 1 !== preg_match(Field::PATH_PATTERN, $path)) {
                continue;
            }
            if (\is_array($value)) {
                $values = [];
                foreach (\array_slice($value, 0, self::MAX_FILTER_VALUES, true) as $key => $item) {
                    $item = $text($item);
                    if (null !== $item && (\is_int($key) || 1 === preg_match('/^[a-z]{1,10}$/', $key))) {
                        $values[$key] = $item;
                    }
                }
                if ([] !== $values) {
                    $filters[$path] = $values;
                }
            } elseif (null !== $text($value)) {
                $filters[$path] = (string) $text($value);
            }
        }

        return $filters;
    }

    /**
     * Query string of this list, without the default values.
     *
     * @return array<string, int|string|array<string, string|array<string>>>
     */
    public function toParameters(): array
    {
        $parameters = array_filter(
            ['page' => $this->page, 'perPage' => $this->perPage, 'sort' => $this->sort, 'direction' => $this->direction, 'q' => $this->search],
            static fn (int|string|null $value, string $key): bool => null !== $value && '' !== $value && ('page' !== $key || 1 !== $value),
            \ARRAY_FILTER_USE_BOTH,
        );
        if ([] !== $this->filters) {
            $parameters['f'] = $this->filters;
        }

        return $parameters;
    }
}

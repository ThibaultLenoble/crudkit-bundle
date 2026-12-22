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
        $query = $request->query;

        $page = filter_var($query->get('page'), \FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => self::MAX_PAGE]]);
        $sort = $query->get('sort');
        $direction = $query->get('direction');
        $search = $query->get('q');

        return new self(
            \is_int($page) ? $page : 1,
            \is_string($sort) && 1 === preg_match(Field::PATH_PATTERN, $sort) ? $sort : null,
            \in_array($direction, ['asc', 'desc'], true) ? $direction : null,
            \is_string($search) ? mb_substr(trim($search), 0, self::MAX_SEARCH_LENGTH) : '',
        );
    }
}

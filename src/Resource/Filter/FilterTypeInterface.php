<?php

declare(strict_types=1);

namespace Tlenoble\CoreBundle\Resource\Filter;

use Doctrine\ORM\QueryBuilder;

/**
 * A kind of filter (boolean, date range...). Registered with #[AsFilterType('name')], which
 * tags the service; ResourcePass refuses a filter whose type is not registered.
 *
 * The raw value comes from the query string (f[path], f[path][from]...): normalize() checks
 * it and returns null when it is empty or invalid, so a bad value never reaches the query;
 * apply() adds a condition with parameters only.
 */
interface FilterTypeInterface
{
    public const string TAG = 'tlenoble_core.filter_type';

    /**
     * The checked value, or null: the filter is then not active.
     */
    public function normalize(FilterField $filter, mixed $raw): mixed;

    /**
     * Adds the condition of an active filter.
     *
     * @param string $expression DQL of the field ("e.active", "IDENTITY(e.category)", "j_category.name")
     * @param string $parameter  prefix of the parameters this filter may add
     */
    public function apply(QueryBuilder $builder, FilterField $filter, string $expression, mixed $value, string $parameter): void;

    /**
     * The value as query string parameters under f[path]: "1", ["from" => "2026-01-01"].
     *
     * @return string|array<string, string>|list<string>
     */
    public function toQuery(FilterField $filter, mixed $value): string|array;

    /**
     * Template of the field and of its chip: receives filter, value, name, view and mode
     * ("field" or "chip").
     */
    public function template(): string;

    /**
     * Extra variables of the template (choices to list...), only for the HTML page.
     *
     * @return array<string, mixed>
     */
    public function view(FilterField $filter, mixed $value): array;

    /**
     * Query parameters of the filter in the OpenAPI document: suffix ("", "[from]", "[]") => schema.
     *
     * @return array<string, array<string, mixed>>
     */
    public function openApi(FilterField $filter): array;
}

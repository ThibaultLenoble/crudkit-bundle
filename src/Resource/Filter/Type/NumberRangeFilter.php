<?php

declare(strict_types=1);

namespace Tlenoble\CoreBundle\Resource\Filter\Type;

use Doctrine\ORM\QueryBuilder;
use Tlenoble\CoreBundle\Resource\Filter\AsFilterType;
use Tlenoble\CoreBundle\Resource\Filter\FilterField;
use Tlenoble\CoreBundle\Resource\Filter\FilterTypeInterface;

/**
 * Between two numbers, both optional and included: f[price][min]=10&f[price][max]=50.
 */
#[AsFilterType('number_range')]
final class NumberRangeFilter implements FilterTypeInterface
{
    private const string NUMBER = '/^-?\d{1,15}(\.\d{1,6})?$/';

    /**
     * @return array{min: ?string, max: ?string}|null
     */
    public function normalize(FilterField $filter, mixed $raw): ?array
    {
        if (!\is_array($raw)) {
            return null;
        }
        $bound = static function (mixed $value): ?string {
            $value = \is_string($value) ? str_replace(',', '.', trim($value)) : '';

            return 1 === preg_match(self::NUMBER, $value) ? $value : null;
        };
        $range = ['min' => $bound($raw['min'] ?? null), 'max' => $bound($raw['max'] ?? null)];

        return null === $range['min'] && null === $range['max'] ? null : $range;
    }

    public function apply(QueryBuilder $builder, FilterField $filter, string $expression, mixed $value, string $parameter): void
    {
        if (!\is_array($value)) {
            return;
        }
        foreach (['min' => '>=', 'max' => '<='] as $bound => $operator) {
            if (\is_string($value[$bound] ?? null)) {
                $builder->andWhere($expression . ' ' . $operator . ' :' . $parameter . '_' . $bound)
                    ->setParameter($parameter . '_' . $bound, $value[$bound]);
            }
        }
    }

    public function toQuery(FilterField $filter, mixed $value): array
    {
        $query = [];
        foreach (['min', 'max'] as $bound) {
            if (\is_array($value) && \is_string($value[$bound] ?? null)) {
                $query[$bound] = $value[$bound];
            }
        }

        return $query;
    }

    public function template(): string
    {
        return '@TlenobleCore/filter/number_range.html.twig';
    }

    public function view(FilterField $filter, mixed $value): array
    {
        return [];
    }

    public function openApi(FilterField $filter): array
    {
        return ['[min]' => ['type' => 'number'], '[max]' => ['type' => 'number']];
    }
}

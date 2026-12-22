<?php

declare(strict_types=1);

namespace Tlenoble\CoreBundle\Resource\Filter\Type;

use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\QueryBuilder;
use Tlenoble\CoreBundle\Resource\Filter\AsFilterType;
use Tlenoble\CoreBundle\Resource\Filter\FilterField;
use Tlenoble\CoreBundle\Resource\Filter\FilterTypeInterface;

/**
 * Between two days, both optional and included: f[createdAt][from]=2026-01-01&f[createdAt][to]=2026-01-31.
 * Option "datetime": the column holds a time, the last day counts up to its end.
 */
#[AsFilterType('date_range')]
final class DateRangeFilter implements FilterTypeInterface
{
    /**
     * @return array{from: ?\DateTimeImmutable, to: ?\DateTimeImmutable}|null
     */
    public function normalize(FilterField $filter, mixed $raw): ?array
    {
        if (!\is_array($raw)) {
            return null;
        }
        $day = static function (mixed $value): ?\DateTimeImmutable {
            if (!\is_string($value) || 1 !== preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)) {
                return null;
            }
            $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $value);

            // Refuses 2026-02-31, that PHP would roll over to March
            return false !== $date && $date->format('Y-m-d') === $value ? $date : null;
        };
        $range = ['from' => $day($raw['from'] ?? null), 'to' => $day($raw['to'] ?? null)];

        return !$range['from'] instanceof \DateTimeImmutable && !$range['to'] instanceof \DateTimeImmutable ? null : $range;
    }

    public function apply(QueryBuilder $builder, FilterField $filter, string $expression, mixed $value, string $parameter): void
    {
        if (!\is_array($value)) {
            return;
        }
        $datetime = '1' === $filter->option('datetime');
        $type = $datetime ? Types::DATETIME_IMMUTABLE : Types::DATE_IMMUTABLE;

        if (($value['from'] ?? null) instanceof \DateTimeImmutable) {
            $builder->andWhere($expression . ' >= :' . $parameter . '_from')->setParameter($parameter . '_from', $value['from'], $type);
        }
        if (($value['to'] ?? null) instanceof \DateTimeImmutable) {
            $datetime
                ? $builder->andWhere($expression . ' < :' . $parameter . '_to')->setParameter($parameter . '_to', $value['to']->modify('+1 day'), $type)
                : $builder->andWhere($expression . ' <= :' . $parameter . '_to')->setParameter($parameter . '_to', $value['to'], $type);
        }
    }

    public function toQuery(FilterField $filter, mixed $value): array
    {
        $query = [];
        foreach (['from', 'to'] as $bound) {
            if (\is_array($value) && ($value[$bound] ?? null) instanceof \DateTimeImmutable) {
                $query[$bound] = $value[$bound]->format('Y-m-d');
            }
        }

        return $query;
    }

    public function template(): string
    {
        return '@TlenobleCore/filter/date_range.html.twig';
    }

    public function view(FilterField $filter, mixed $value): array
    {
        return ['query' => $this->toQuery($filter, $value)];
    }

    public function openApi(FilterField $filter): array
    {
        return ['[from]' => ['type' => 'string', 'format' => 'date'], '[to]' => ['type' => 'string', 'format' => 'date']];
    }
}

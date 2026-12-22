<?php

declare(strict_types=1);

namespace Tlenoble\CoreBundle\Resource\Filter\Type;

use Doctrine\DBAL\ParameterType;
use Doctrine\ORM\QueryBuilder;
use Tlenoble\CoreBundle\Resource\Filter\AsFilterType;
use Tlenoble\CoreBundle\Resource\Filter\FilterField;
use Tlenoble\CoreBundle\Resource\Filter\FilterTypeInterface;

/**
 * Yes / no / any: f[active]=1 or 0.
 */
#[AsFilterType('boolean')]
final class BooleanFilter implements FilterTypeInterface
{
    public function normalize(FilterField $filter, mixed $raw): ?bool
    {
        return match ($raw) {
            '1', 'true' => true,
            '0', 'false' => false,
            default => null,
        };
    }

    public function apply(QueryBuilder $builder, FilterField $filter, string $expression, mixed $value, string $parameter): void
    {
        $builder->andWhere($expression . ' = :' . $parameter)->setParameter($parameter, true === $value, ParameterType::BOOLEAN);
    }

    public function toQuery(FilterField $filter, mixed $value): string
    {
        return true === $value ? '1' : '0';
    }

    public function template(): string
    {
        return '@TlenobleCore/filter/boolean.html.twig';
    }

    public function view(FilterField $filter, mixed $value): array
    {
        return [];
    }

    public function openApi(FilterField $filter): array
    {
        return ['' => ['type' => 'boolean']];
    }
}

<?php

declare(strict_types=1);

namespace Tlenoble\CoreBundle\Resource\Filter\Type;

use Doctrine\ORM\QueryBuilder;
use Tlenoble\CoreBundle\Resource\Filter\AsFilterType;
use Tlenoble\CoreBundle\Resource\Filter\FilterField;
use Tlenoble\CoreBundle\Resource\Filter\FilterTypeInterface;

/**
 * Text that contains the value, case-insensitive: f[reference]=ab12.
 */
#[AsFilterType('text')]
final class TextFilter implements FilterTypeInterface
{
    public const int MAX_LENGTH = 100;

    public function normalize(FilterField $filter, mixed $raw): ?string
    {
        if (!\is_string($raw)) {
            return null;
        }
        $value = mb_substr(trim($raw), 0, self::MAX_LENGTH);

        return '' === $value ? null : $value;
    }

    public function apply(QueryBuilder $builder, FilterField $filter, string $expression, mixed $value, string $parameter): void
    {
        // "!" escapes the LIKE wildcards typed by the user
        $like = str_replace(['!', '%', '_'], ['!!', '!%', '!_'], mb_strtolower(\is_string($value) ? $value : ''));
        $builder->andWhere('LOWER(' . $expression . ') LIKE :' . $parameter . " ESCAPE '!'")->setParameter($parameter, '%' . $like . '%');
    }

    public function toQuery(FilterField $filter, mixed $value): string
    {
        return \is_string($value) ? $value : '';
    }

    public function template(): string
    {
        return '@TlenobleCore/filter/text.html.twig';
    }

    public function view(FilterField $filter, mixed $value): array
    {
        return [];
    }

    public function openApi(FilterField $filter): array
    {
        return ['' => ['type' => 'string', 'maxLength' => self::MAX_LENGTH]];
    }
}

<?php

declare(strict_types=1);

namespace Tlenoble\CoreBundle\Resource\Filter\Type;

use Doctrine\ORM\QueryBuilder;
use Tlenoble\CoreBundle\Resource\Filter\AsFilterType;
use Tlenoble\CoreBundle\Resource\Filter\FilterField;
use Tlenoble\CoreBundle\Resource\Filter\FilterTypeInterface;

/**
 * One or several cases of a backed enum (option "enum"): f[status][]=draft&f[status][]=sent.
 */
#[AsFilterType('choice')]
final class ChoiceFilter implements FilterTypeInterface
{
    /**
     * @return list<\BackedEnum>|null
     */
    public function normalize(FilterField $filter, mixed $raw): ?array
    {
        $enum = $this->enum($filter);
        $cases = [];
        foreach (\is_array($raw) ? \array_slice($raw, 0, 50) : [$raw] as $value) {
            $case = \is_string($value) || \is_int($value) ? $enum::tryFrom($value) : null;
            if (null !== $case && !\in_array($case, $cases, true)) {
                $cases[] = $case;
            }
        }

        return [] === $cases ? null : $cases;
    }

    public function apply(QueryBuilder $builder, FilterField $filter, string $expression, mixed $value, string $parameter): void
    {
        $builder->andWhere($expression . ' IN (:' . $parameter . ')')->setParameter($parameter, array_map(
            static fn (mixed $case): int|string => $case instanceof \BackedEnum ? $case->value : '',
            \is_array($value) ? $value : [],
        ));
    }

    public function toQuery(FilterField $filter, mixed $value): array
    {
        $values = [];
        foreach (\is_array($value) ? $value : [] as $case) {
            if ($case instanceof \BackedEnum) {
                $values[] = (string) $case->value;
            }
        }

        return $values;
    }

    public function template(): string
    {
        return '@TlenobleCore/filter/choice.html.twig';
    }

    public function view(FilterField $filter, mixed $value): array
    {
        $choices = [];
        foreach ($this->enum($filter)::cases() as $case) {
            $choices[(string) $case->value] = ucfirst(strtolower(str_replace('_', ' ', (string) preg_replace('/(?<!^)[A-Z]/', ' $0', $case->name))));
        }

        return ['choices' => $choices, 'selected' => $this->toQuery($filter, $value)];
    }

    public function openApi(FilterField $filter): array
    {
        return ['[]' => ['type' => 'string', 'enum' => array_map(static fn (\BackedEnum $case): string => (string) $case->value, $this->enum($filter)::cases())]];
    }

    /**
     * @return class-string<\BackedEnum>
     */
    private function enum(FilterField $filter): string
    {
        $enum = $filter->option('enum');
        if (null === $enum || !is_a($enum, \BackedEnum::class, true)) {
            throw new \LogicException(\sprintf('Filter "%s": option "enum" must be a backed enum.', $filter->path));
        }

        return $enum;
    }
}

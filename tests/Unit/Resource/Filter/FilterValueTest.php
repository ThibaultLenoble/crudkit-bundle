<?php

declare(strict_types=1);

namespace Tlenoble\CoreBundle\Tests\Unit\Resource\Filter;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Tlenoble\CoreBundle\Resource\Filter\FilterField;
use Tlenoble\CoreBundle\Resource\Filter\Type\BooleanFilter;
use Tlenoble\CoreBundle\Resource\Filter\Type\ChoiceFilter;
use Tlenoble\CoreBundle\Resource\Filter\Type\DateRangeFilter;
use Tlenoble\CoreBundle\Resource\Filter\Type\NumberRangeFilter;
use Tlenoble\CoreBundle\Resource\Filter\Type\TextFilter;
use Tlenoble\CoreBundle\Resource\ListQuery;
use Tlenoble\CoreBundle\Resource\SearchMode;

/**
 * A value that is not exactly what the type expects deactivates the filter: it never reaches the query.
 */
final class FilterValueTest extends TestCase
{
    /**
     * @return iterable<string, array{mixed, ?bool}>
     */
    public static function booleans(): iterable
    {
        yield 'one' => ['1', true];
        yield 'zero' => ['0', false];
        yield 'word' => ['yes', null];
        yield 'array' => [['1'], null];
        yield 'empty' => ['', null];
    }

    #[DataProvider('booleans')]
    public function testBoolean(mixed $raw, ?bool $expected): void
    {
        self::assertSame($expected, new BooleanFilter()->normalize(new FilterField('active', 'boolean'), $raw));
    }

    public function testNumberRangeKeepsOnlyNumbers(): void
    {
        $filter = new FilterField('price', 'number_range');
        $type = new NumberRangeFilter();

        self::assertSame(['min' => '10.5', 'max' => null], $type->normalize($filter, ['min' => '10,5', 'max' => '1; DROP']));
        self::assertNull($type->normalize($filter, ['min' => 'abc']));
        self::assertNull($type->normalize($filter, '10'));
        self::assertSame(['min' => '10.5'], $type->toQuery($filter, ['min' => '10.5', 'max' => null]));
    }

    public function testDateRangeRefusesImpossibleDays(): void
    {
        $filter = new FilterField('createdAt', 'date_range');
        $type = new DateRangeFilter();

        self::assertNull($type->normalize($filter, ['from' => '2026-02-31']));
        self::assertNull($type->normalize($filter, ['from' => '01/02/2026']));
        $range = $type->normalize($filter, ['from' => '2026-02-01', 'to' => 'x']);
        self::assertSame(['from' => '2026-02-01'], $type->toQuery($filter, $range));
    }

    public function testChoiceKeepsTheCasesOfTheEnum(): void
    {
        $filter = new FilterField('mode', 'choice', options: ['enum' => SearchMode::class]);
        $type = new ChoiceFilter();

        self::assertSame([SearchMode::Exact], $type->normalize($filter, ['exact', 'nope', 'exact']));
        self::assertNull($type->normalize($filter, ['nope']));
        self::assertSame(['exact'], $type->toQuery($filter, [SearchMode::Exact]));
    }

    public function testChoiceNeedsABackedEnum(): void
    {
        $this->expectException(\LogicException::class);

        new ChoiceFilter()->normalize(new FilterField('mode', 'choice', options: ['enum' => \stdClass::class]), 'a');
    }

    public function testTextIsTrimmedAndBounded(): void
    {
        $type = new TextFilter();
        $filter = new FilterField('reference', 'text');

        self::assertNull($type->normalize($filter, '   '));
        self::assertSame(TextFilter::MAX_LENGTH, mb_strlen((string) $type->normalize($filter, str_repeat('a', 500))));
    }

    public function testListQueryBoundsTheShapeOfTheFilters(): void
    {
        $query = ListQuery::fromParameters(['f' => [
            'price' => ['min' => '1', 'max' => ['deep']],
            'bad path' => '1',
            'active' => '1',
            'empty' => '',
            'list' => array_fill(0, 80, 'x'),
        ]]);

        self::assertSame(['min' => '1'], $query->filters['price'] ?? null);
        self::assertSame('1', $query->filters['active'] ?? null);
        self::assertArrayNotHasKey('bad path', $query->filters);
        self::assertArrayNotHasKey('empty', $query->filters);
        self::assertCount(ListQuery::MAX_FILTER_VALUES, (array) ($query->filters['list'] ?? null));
        self::assertSame($query->filters, ListQuery::fromParameters($query->toParameters())->filters);
    }
}

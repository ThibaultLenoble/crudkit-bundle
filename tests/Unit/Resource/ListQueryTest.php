<?php

declare(strict_types=1);

namespace CrudKit\Bundle\Tests\Unit\Resource;

use CrudKit\Bundle\Resource\ListQuery;
use PHPUnit\Framework\TestCase;

final class ListQueryTest extends TestCase
{
    public function testParametersLeaveTheDefaultsOut(): void
    {
        self::assertSame([], new ListQuery()->toParameters());
        self::assertSame(['page' => 3, 'sort' => 'price', 'direction' => 'desc', 'q' => 'lamp'], new ListQuery(3, 'price', 'desc', 'lamp')->toParameters());
    }

    public function testKeptValuesAreValidatedAgain(): void
    {
        $query = ListQuery::fromParameters(['page' => '-1', 'sort' => 'price; DROP', 'direction' => 'sideways', 'q' => ['array']]);

        self::assertSame([], $query->toParameters());
    }
}

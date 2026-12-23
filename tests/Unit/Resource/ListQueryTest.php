<?php

declare(strict_types=1);

namespace Tlenoble\CoreBundle\Tests\Unit\Resource;

use PHPUnit\Framework\TestCase;
use Tlenoble\CoreBundle\Resource\ListQuery;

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

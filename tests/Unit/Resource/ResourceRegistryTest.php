<?php

declare(strict_types=1);

namespace CrudKit\Bundle\Tests\Unit\Resource;

use CrudKit\Bundle\Resource\ResourceRegistry;
use PHPUnit\Framework\TestCase;

final class ResourceRegistryTest extends TestCase
{
    public function testUnknownNameIsAProgrammingError(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('No resource is named "invoice".');

        new ResourceRegistry()->get('invoice');
    }
}

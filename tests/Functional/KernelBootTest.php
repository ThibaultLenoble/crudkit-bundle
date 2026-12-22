<?php

declare(strict_types=1);

namespace Tlenoble\CoreBundle\Tests\Functional;

use Doctrine\DBAL\Connection;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

final class KernelBootTest extends KernelTestCase
{
    public function testHostApplicationBootsWithTheBundle(): void
    {
        self::bootKernel();

        self::assertSame('/admin', self::getContainer()->getParameter('tlenoble_core.route_prefix'));
    }

    public function testTestsUseTheirOwnDatabase(): void
    {
        self::bootKernel();
        $connection = self::getContainer()->get('doctrine.dbal.default_connection');
        self::assertInstanceOf(Connection::class, $connection);

        self::assertStringEndsWith('_test', (string) $connection->getDatabase());
    }
}

<?php

declare(strict_types=1);

namespace CrudKit\Bundle\Tests\Unit\Http;

use CrudKit\Bundle\Security\Http\ClientIp;
use PHPUnit\Framework\TestCase;

final class ClientIpTest extends TestCase
{
    public function testAddressesOfOneIpv6ConnectionCountAsOne(): void
    {
        self::assertSame(ClientIp::network('2001:db8:1:2::1'), ClientIp::network('2001:db8:1:2:ffff::9'));
        self::assertNotSame(ClientIp::network('2001:db8:1:2::1'), ClientIp::network('2001:db8:1:3::1'));
    }

    public function testIpv4AddressesStayApart(): void
    {
        self::assertSame('203.0.113.7', ClientIp::network('203.0.113.7'));
        self::assertSame('', ClientIp::network(null));
    }
}

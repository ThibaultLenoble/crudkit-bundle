<?php

declare(strict_types=1);

namespace CrudKit\Bundle\Security\Http;

use Symfony\Component\HttpFoundation\IpUtils;

/**
 * What a rate limiter counts as one client.
 */
final class ClientIp
{
    /**
     * An IPv4 address, or the /64 network of an IPv6 one: a single connection owns all of it, and
     * would get new attempts with each of its addresses.
     */
    public static function network(?string $ip): string
    {
        return false === filter_var($ip, \FILTER_VALIDATE_IP, \FILTER_FLAG_IPV6) ? (string) $ip : IpUtils::anonymize((string) $ip, 0, 8);
    }
}

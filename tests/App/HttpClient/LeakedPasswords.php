<?php

declare(strict_types=1);

namespace CrudKit\Bundle\Tests\App\HttpClient;

use Symfony\Component\HttpClient\Response\MockResponse;
use Symfony\Contracts\HttpClient\ResponseInterface;

/**
 * Answers of the Have I Been Pwned range API, without network: LEAKED is in a breach, any other
 * password is not. Every other request of the tests fails loudly.
 */
final class LeakedPasswords
{
    /** Long and strong enough for the other rules: only the breach refuses it */
    public const string LEAKED = 'Tr0ub4dor&3-correct-horse';

    public function __invoke(string $method, string $url): ResponseInterface
    {
        if (1 !== preg_match('#^https://api\.pwnedpasswords\.com/range/([0-9A-F]{5})$#', $url, $match)) {
            throw new \LogicException('Unexpected HTTP request in the tests: ' . $method . ' ' . $url);
        }

        $hash = strtoupper(hash('sha1', self::LEAKED));
        $body = str_starts_with($hash, $match[1]) ? substr($hash, 5) . ":42\r\n" : '';

        return new MockResponse($body . "0000000000000000000000000000000000A:1\r\n");
    }
}

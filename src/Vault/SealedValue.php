<?php

declare(strict_types=1);

namespace CrudKit\Bundle\Vault;

/**
 * A value sealed by the browser of its owner: "s1.<owner>.<key>.<iv>.<data>". The server reads
 * whose it is, never what it says.
 */
final readonly class SealedValue
{
    public const int MAX_LENGTH = 200_000;

    private const string PATTERN = '/^s1\.([0-9a-f]{8}(?:-[0-9a-f]{4}){3}-[0-9a-f]{12})\.([0-9a-f]{8}(?:-[0-9a-f]{4}){3}-[0-9a-f]{12})\.[\w-]{16}\.[\w-]{22,}$/D';

    private function __construct(
        public string $owner,
        public string $key,
    ) {
    }

    public static function parse(mixed $value): ?self
    {
        return \is_string($value) && \strlen($value) <= self::MAX_LENGTH && 1 === preg_match(self::PATTERN, $value, $match) ? new self($match[1], $match[2]) : null;
    }
}

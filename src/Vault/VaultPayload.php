<?php

declare(strict_types=1);

namespace CrudKit\Bundle\Vault;

use Symfony\Component\Uid\Uuid;

/**
 * Shapes of what crypto.js sends. The server cannot open it: it refuses what could not be right,
 * a key in clear or a weak derivation.
 */
final class VaultPayload
{
    private const int MIN_ITERATIONS = 600_000;

    /**
     * First 125 bits of the SHA-256 of the key, in base32: the same as codeOf() in crypto.js.
     */
    public static function codeOf(string $publicKey): string
    {
        $bits = '';
        foreach (str_split(hash('sha256', (string) base64_decode(strtr($publicKey, '-_', '+/'), true), true)) as $byte) {
            $bits .= str_pad(decbin(\ord($byte[0])), 8, '0', \STR_PAD_LEFT);
        }
        $code = '';
        foreach (str_split(substr($bits, 0, 125), 5) as $five) {
            $code .= 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567'[(int) bindec($five)];
        }

        return $code;
    }

    /**
     * @return array{salt: string, iterations: int, iv: string, data: string}
     */
    public static function blob(mixed $value, string $field): array
    {
        $iterations = \is_array($value) ? $value['iterations'] ?? null : null;
        if (!\is_array($value) || !\is_int($iterations) || $iterations < self::MIN_ITERATIONS || $iterations > 100 * self::MIN_ITERATIONS) {
            throw new VaultException($field, 'core.vault.malformed');
        }

        return [
            'salt' => self::encoded($value['salt'] ?? null, $field, 22, 64),
            'iterations' => $iterations,
            'iv' => self::encoded($value['iv'] ?? null, $field, 16, 16),
            'data' => self::encoded($value['data'] ?? null, $field, 1000, 8000),
        ];
    }

    /**
     * @return array{Uuid, string}
     */
    public static function key(mixed $value, string $field): array
    {
        $id = \is_array($value) ? $value['id'] ?? null : null;
        if (!\is_array($value) || !\is_string($id) || !Uuid::isValid($id)) {
            throw new VaultException($field, 'core.vault.malformed');
        }

        return [Uuid::fromString($id), self::wrapped($value['wrapped'] ?? null, $field)];
    }

    public static function wrapped(mixed $value, string $field): string
    {
        if (!\is_string($value) || 1 !== preg_match('/^(?:[\w-]{16}\.[\w-]{22,200}|[\w-]{500,1000})$/D', $value)) {
            throw new VaultException($field, 'core.vault.malformed');
        }

        return $value;
    }

    public static function encoded(mixed $value, string $field, int $min, int $max): string
    {
        if (!\is_string($value) || \strlen($value) < $min || \strlen($value) > $max || 1 !== preg_match('/^[\w-]+$/D', $value)) {
            throw new VaultException($field, 'core.vault.malformed');
        }

        return $value;
    }
}

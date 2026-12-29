<?php

declare(strict_types=1);

namespace CrudKit\Bundle\User;

use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\KeyManagement\BlindIndex;
use Symfony\Component\KeyManagement\BlindIndex\Projection\Email;
use Symfony\Component\KeyManagement\Ciphertext;
use Symfony\Component\KeyManagement\DataKeyGeneratorInterface;

/**
 * Keyed hash of an e-mail address (crud_kit.encryption): finds a user, and keeps an address
 * unique, in a table that only holds encrypted ones. Without the key, nobody can test an address.
 */
final class EmailIndex
{
    private ?BlindIndex $index = null;

    public function __construct(
        #[Autowire(param: 'crud_kit.encryption.enabled')]
        private readonly bool $enabled,
        #[Autowire(param: 'crud_kit.encryption.key')]
        private readonly string $key,
        #[Autowire(param: 'crud_kit.encryption.index_key')]
        #[\SensitiveParameter]
        private readonly string $wrappedKey,
        private readonly ?DataKeyGeneratorInterface $keys = null,
    ) {
    }

    public function isEnabled(): bool
    {
        return $this->enabled;
    }

    public function of(#[\SensitiveParameter] string $email): string
    {
        return ($this->index ??= $this->open())->of(mb_strtolower(trim($email)));
    }

    /**
     * A new index key, wrapped by the master key: useless without it, so it may sit in an
     * environment variable (crud_kit.encryption.index_key).
     */
    public function generateKey(): string
    {
        return base64_encode($this->keys()->generateDataKey($this->key, 32)->wrapped->blob);
    }

    private function open(): BlindIndex
    {
        $blob = base64_decode($this->wrappedKey, true);
        if (false === $blob || '' === $blob) {
            throw new \LogicException('crud_kit.encryption.index_key is empty or malformed: create it with "core:encryption:index-key".');
        }

        return new BlindIndex($this->keys(), new Ciphertext($blob, $this->key), 'crud_kit.user_email', new Email());
    }

    private function keys(): DataKeyGeneratorInterface
    {
        return $this->keys ?? throw new \LogicException('Encryption needs a client in "key_management.clients", and "key_management.default_client" when there are several.');
    }
}

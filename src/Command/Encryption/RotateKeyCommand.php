<?php

declare(strict_types=1);

namespace CrudKit\Bundle\Command\Encryption;

use CrudKit\Bundle\User\EmailIndex;
use CrudKit\Bundle\User\EncryptedColumns;
use Symfony\Component\Console\Attribute\Argument;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\KeyManagement\Bridge\DoctrineDbal\EncryptedType;
use Symfony\Component\KeyManagement\Ciphertext;
use Symfony\Component\KeyManagement\DataKeyGeneratorInterface;
use Symfony\Component\KeyManagement\Dsn;
use Symfony\Component\KeyManagement\Envelope;
use Symfony\Component\KeyManagement\EnvelopeEncrypter;
use Symfony\Component\KeyManagement\Exception\DecryptionFailedException;
use Symfony\Component\KeyManagement\Exception\ExceptionInterface;
use Symfony\Component\KeyManagement\Exception\InvalidArgumentException;
use Symfony\Component\KeyManagement\Exception\LogicException;
use Symfony\Component\KeyManagement\Factory\KmsFactoryInterface;
use Symfony\Component\KeyManagement\SelfContainedFormat;

/**
 * Encrypts every value again with the master key now configured, reading them with the former one.
 * The former key is given for this command only, never configured. Can be run again after a cut:
 * a value the new key opens is left as it is. See docs/incident.md.
 */
#[AsCommand(name: 'core:encryption:rotate-key', description: 'Encrypt every value again with a new master key')]
final class RotateKeyCommand
{
    public function __construct(
        private readonly EncryptedColumns $columns,
        private readonly EmailIndex $index,
        #[Autowire(param: 'crud_kit.encryption.key')]
        private readonly string $key,
        private readonly ?DataKeyGeneratorInterface $keys = null,
        #[Autowire(service: 'key_management.factory')]
        private readonly ?KmsFactoryInterface $factory = null,
    ) {
    }

    public function __invoke(
        SymfonyStyle $io,
        #[Argument(description: 'DSN of the former key, as in key_management.clients: sodium+dir:///etc/my-app/former-keys')]
        #[\SensitiveParameter]
        string $former,
    ): int {
        if (!$this->keys instanceof DataKeyGeneratorInterface || !$this->factory instanceof KmsFactoryInterface) {
            $io->error('Nothing is encrypted here: no client in "key_management.clients".');

            return Command::FAILURE;
        }

        try {
            $formerKeys = $this->factory->create(Dsn::fromString($former));
            if (!$formerKeys instanceof DataKeyGeneratorInterface) {
                throw new InvalidArgumentException('This kind of key cannot open the values.');
            }
            $this->check($formerKeys);
            $columns = $this->columns->all();
        } catch (ExceptionInterface $exception) {
            $io->error($exception->getMessage());

            return Command::FAILURE;
        }

        $current = new EnvelopeEncrypter($this->keys);
        $previous = new EnvelopeEncrypter($formerKeys);
        $unreadable = [];
        foreach ($columns as $entity => [$metadata, $fields]) {
            $rewrite = static function (string $stored, EncryptedType $type, string $where) use ($current, $previous, &$unreadable): ?array {
                $context = self::contextOf($type);
                $envelope = self::envelope($stored);
                if ($envelope instanceof Envelope && null !== self::open($current, $envelope, $context)) {
                    return null;
                }
                $plain = $envelope instanceof Envelope ? self::open($previous, $envelope, $context) : null;
                if (!$envelope instanceof Envelope || null === $plain) {
                    $unreadable[] = $where;

                    return null;
                }

                // The name of the key is part of what is authenticated: it does not change
                return [(string) $current->encrypt((string) $envelope->keyId, $plain, $context), $plain];
            };
            $count = $this->columns->rewrite($metadata, $fields, $rewrite);
            $io->writeln(\sprintf('%s: %d row(s) encrypted again.', $entity, $count));
        }

        if ([] !== $unreadable) {
            $io->error([
                \sprintf('Neither key opens %d value(s), left as they are. Keep the former key.', \count($unreadable)),
                implode("\n", \array_slice($unreadable, 0, 20)),
                'Never encrypted: "core:encryption:encrypt-existing". Kept in a store: "key-management:rewrap-data-keys".',
            ]);

            return Command::FAILURE;
        }
        $io->success('Done. The backups made before this still open with the former key: keep it away from here, or destroy both.');

        return Command::SUCCESS;
    }

    /**
     * Before anything is written: the new key is another one, and the index key goes with it.
     */
    private function check(DataKeyGeneratorInterface $formerKeys): void
    {
        $probe = $this->keys?->generateDataKey($this->key)->wrapped ?? throw new LogicException('No key.');
        if (self::unwraps($formerKeys, $probe)) {
            throw new LogicException('The key configured is still the former one: configure the new one first.');
        }
        if (!$this->index->isEnabled()) {
            return;
        }

        try {
            $this->index->of('probe@example.com');
        } catch (DecryptionFailedException $e) {
            throw new LogicException('crud_kit.encryption.index_key goes with the former key: create another one with "core:encryption:index-key".', previous: $e);
        }
    }

    private static function unwraps(DataKeyGeneratorInterface $keys, Ciphertext $wrapped): bool
    {
        try {
            $keys->unwrapDataKey($wrapped);
        } catch (ExceptionInterface) {
            return false;
        }

        return true;
    }

    /**
     * Null for a value never encrypted, or whose key is in a store.
     */
    private static function envelope(string $stored): ?Envelope
    {
        try {
            $envelope = Envelope::fromBytes($stored);
        } catch (InvalidArgumentException) {
            return null;
        }

        return $envelope->format instanceof SelfContainedFormat ? $envelope : null;
    }

    /**
     * Null when this key does not open the value. A key service that does not answer stops the command.
     */
    private static function open(EnvelopeEncrypter $keys, Envelope $envelope, string $context): ?string
    {
        try {
            return $keys->decrypt($envelope, $context);
        } catch (DecryptionFailedException) {
            return null;
        }
    }

    /**
     * What Symfony authenticates with each value of a column. It has no accessor, and computing it
     * here would break without a word the day Symfony changes it.
     */
    private static function contextOf(EncryptedType $type): string
    {
        $context = new \ReflectionProperty(EncryptedType::class, 'context')->getValue($type);

        return \is_string($context) ? $context : throw new LogicException('This version of symfony/doctrine-dbal-key-management is not supported.');
    }
}

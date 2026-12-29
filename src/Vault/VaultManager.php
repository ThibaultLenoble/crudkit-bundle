<?php

declare(strict_types=1);

namespace CrudKit\Bundle\Vault;

use CrudKit\Bundle\Entity\User\AbstractUser;
use CrudKit\Bundle\Entity\Vault\Vault;
use CrudKit\Bundle\Entity\Vault\VaultKey;
use CrudKit\Bundle\Entity\Vault\VaultReader;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;
use Symfony\Bridge\Doctrine\Types\UuidType;
use Symfony\Component\Uid\Uuid;

/**
 * Keeps the keys that the browsers make (assets/scripts/vault/crypto.js) and hands them to the
 * people the owner chose. It could not open a value: it checks shapes, owners and dates.
 */
final class VaultManager
{
    private const int MIN_ITERATIONS = 600_000;
    private const int MAX_READERS = 50;

    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly ClockInterface $clock,
    ) {
    }

    public function find(AbstractUser $user): ?Vault
    {
        return $this->entityManager->getRepository(Vault::class)->findOneBy(['user' => $user]);
    }

    /**
     * Everything the browser of the owner needs.
     *
     * @return array<string, mixed>
     */
    public function state(AbstractUser $user): array
    {
        $vault = $this->find($user);
        $readers = $this->readers($user);
        $publicKeys = [];
        foreach ($this->entityManager->getRepository(Vault::class)->findBy(['user' => array_map(static fn (VaultReader $reader): AbstractUser => $reader->getReader(), $readers)]) as $other) {
            $publicKeys[$other->getUser()->getId()->toRfc4122()] = $other->getPublicKey();
        }

        return [
            'user' => $user->getId()->toRfc4122(),
            'vault' => $vault instanceof Vault ? [
                'public_key' => $vault->getPublicKey(),
                'private_key' => $vault->getPrivateKey(),
                'recovery_key' => $vault->getRecoveryKey(),
                'current_key' => $vault->getCurrentKey()->toRfc4122(),
                'keys' => $this->keys($user, $user),
            ] : null,
            'readers' => array_map(static fn (VaultReader $reader): array => [
                'id' => $reader->getReader()->getId()->toRfc4122(),
                'email' => $reader->getReader()->getEmail(),
                'public_key' => $publicKeys[$reader->getReader()->getId()->toRfc4122()] ?? null,
                'proof' => $reader->getProof(),
                'expires_at' => $reader->getExpiresAt()?->format(\DATE_ATOM),
            ], $readers),
            // Their date is over: the browser removes them, with a new key, before it seals anything
            'ended' => $this->ended($user),
            'owners' => array_map(static fn (VaultReader $reader): array => [
                'id' => $reader->getOwner()->getId()->toRfc4122(),
                'email' => $reader->getOwner()->getEmail(),
                'expires_at' => $reader->getExpiresAt()?->format(\DATE_ATOM),
            ], $this->owners($user)),
        ];
    }

    /**
     * @param array<mixed> $data {public_key, private_key, recovery_key, key: {id, wrapped}}
     *
     * @throws VaultException
     */
    public function create(AbstractUser $user, array $data): void
    {
        if ($this->find($user) instanceof Vault) {
            throw new VaultException('', 'core.vault.exists');
        }
        $publicKey = self::encoded($data['public_key'] ?? null, 'public_key', 500, 1000);
        [$key, $wrapped] = self::key($data['key'] ?? null, 'key');

        $this->entityManager->persist(new Vault(
            $user,
            $publicKey,
            self::codeOf($publicKey),
            self::blob($data['private_key'] ?? null, 'private_key'),
            self::blob($data['recovery_key'] ?? null, 'recovery_key'),
            $key,
        ));
        $this->entityManager->persist(new VaultKey($user, $user, $key, $wrapped));
        $this->entityManager->flush();
    }

    /**
     * The same secrets under a new passphrase, and a new recovery code when given.
     *
     * @param array<mixed> $data {private_key, recovery_key?}
     *
     * @throws VaultException
     */
    public function changePassphrase(AbstractUser $user, array $data): void
    {
        $vault = $this->vault($user);
        $privateKey = self::blob($data['private_key'] ?? null, 'private_key');
        if (isset($data['recovery_key'])) {
            $vault->setRecoveryKey(self::blob($data['recovery_key'], 'recovery_key'));
        }
        $vault->setPrivateKey($privateKey);
        $this->entityManager->flush();
    }

    /**
     * The person a code belongs to: their public key, which the browser checks against the code.
     *
     * @return array{id: string, public_key: string}
     *
     * @throws VaultException
     */
    public function lookUp(AbstractUser $owner, string $code): array
    {
        $vault = $this->byCode($owner, $code);

        return ['id' => $vault->getUser()->getId()->toRfc4122(), 'public_key' => $vault->getPublicKey()];
    }

    /**
     * Lets someone read, or changes the end of a permission already given.
     *
     * @param array<mixed> $data {code, keys: [{id, wrapped}], proof, until?: "2027-01-31"}
     *
     * @throws VaultException
     */
    public function allow(AbstractUser $owner, array $data): void
    {
        $this->vault($owner);
        $reader = $this->byCode($owner, \is_string($data['code'] ?? null) ? $data['code'] : '')->getUser();
        $proof = self::wrapped($data['proof'] ?? null, 'proof');
        $expiresAt = $this->until($data['until'] ?? null);
        $keys = [];
        foreach (\is_array($data['keys'] ?? null) ? $data['keys'] : [] as $item) {
            [$key, $wrapped] = self::key($item, 'keys');
            $keys[$key->toRfc4122()] = $wrapped;
        }
        // All of them, or part of the data could not be read
        $own = array_column($this->keys($owner, $owner), 'id');
        if (\count($keys) !== \count($own) || [] !== array_diff($own, array_keys($keys))) {
            throw new VaultException('keys', 'core.vault.stale');
        }

        $this->entityManager->wrapInTransaction(function () use ($owner, $reader, $proof, $expiresAt, $keys): void {
            $this->forget($owner, $reader);
            if (\count($this->readers($owner)) >= self::MAX_READERS) {
                throw new VaultException('code', 'core.vault.too_many');
            }
            $this->entityManager->persist(new VaultReader($owner, $reader, $proof, $expiresAt));
            foreach ($keys as $key => $wrapped) {
                $this->entityManager->persist(new VaultKey($owner, $reader, Uuid::fromString($key), $wrapped));
            }
        });
    }

    /**
     * Ends the access of someone at once. With a new key, what is written next is out of their
     * reach even if they kept the old one.
     *
     * @param array<mixed> $data {} or {key: {id, wrapped}, readers: [{id, wrapped}]}
     *
     * @throws VaultException
     */
    public function remove(AbstractUser $owner, string $readerId, array $data): void
    {
        $vault = $this->vault($owner);
        $removed = array_find(
            $this->entityManager->getRepository(VaultReader::class)->findBy(['owner' => $owner]),
            static fn (VaultReader $reader): bool => $reader->getReader()->getId()->toRfc4122() === $readerId,
        );
        if (!$removed instanceof VaultReader) {
            throw new VaultException('', 'core.vault.unknown_reader');
        }

        $this->entityManager->wrapInTransaction(function () use ($vault, $owner, $removed, $data): void {
            $this->forget($owner, $removed->getReader());
            if (!isset($data['key'])) {
                return;
            }
            [$key, $wrapped] = self::key($data['key'], 'key');
            $this->entityManager->persist(new VaultKey($owner, $owner, $key, $wrapped));
            $vault->setCurrentKey($key);

            $remaining = [];
            foreach ($this->readers($owner) as $reader) {
                $remaining[$reader->getReader()->getId()->toRfc4122()] = $reader->getReader();
            }
            foreach (\is_array($data['readers'] ?? null) ? $data['readers'] : [] as $item) {
                [$id, $wrapped] = self::key($item, 'readers');
                $reader = $remaining[$id->toRfc4122()] ?? throw new VaultException('readers', 'core.vault.stale');
                unset($remaining[$id->toRfc4122()]);
                $this->entityManager->persist(new VaultKey($owner, $reader, $key, $wrapped));
            }
            if ([] !== $remaining) {
                throw new VaultException('readers', 'core.vault.stale');
            }
        });
    }

    /**
     * Keys of the owner wrapped for the reader; none once the permission ended.
     *
     * @return list<array{id: string, wrapped: string}>
     */
    public function keys(AbstractUser $owner, AbstractUser $reader): array
    {
        if (!$this->canRead($reader, $owner)) {
            return [];
        }

        return array_map(
            static fn (VaultKey $key): array => ['id' => $key->getKey()->toRfc4122(), 'wrapped' => $key->getWrapped()],
            array_values($this->entityManager->getRepository(VaultKey::class)->findBy(['owner' => $owner, 'reader' => $reader], ['id' => 'ASC'])),
        );
    }

    /**
     * Whether the owner lets this person read. For the voters of the application: the vault hides
     * the values, the voters decide which items are listed.
     */
    public function canRead(AbstractUser $reader, AbstractUser $owner): bool
    {
        return $reader->getId()->equals($owner->getId())
            || true === $this->entityManager->getRepository(VaultReader::class)->findOneBy(['owner' => $owner, 'reader' => $reader])?->isActive($this->clock->now());
    }

    /**
     * Starts over. What was sealed can never be read again.
     */
    public function reset(AbstractUser $user): void
    {
        $this->entityManager->wrapInTransaction(function () use ($user): void {
            foreach ([VaultReader::class, VaultKey::class] as $class) {
                $repository = $this->entityManager->getRepository($class);
                foreach ([...$repository->findBy(['owner' => $user]), ...$repository->findBy(['reader' => $user])] as $entity) {
                    $this->entityManager->remove($entity);
                }
            }
            $this->entityManager->remove($this->vault($user));
        });
    }

    /**
     * Why this value may not be written by this person, as a translation key; null when it may.
     * Only its owner writes a value, with their current key: the former may be known to someone
     * whose access ended.
     */
    public function refusal(mixed $value, AbstractUser $user): ?string
    {
        $sealed = SealedValue::parse($value);

        return match (true) {
            !$sealed instanceof SealedValue => 'core.vault.in_clear',
            $sealed->owner !== $user->getId()->toRfc4122() => 'core.vault.not_yours',
            $sealed->key !== $this->find($user)?->getCurrentKey()->toRfc4122() => 'core.vault.stale',
            default => null,
        };
    }

    /**
     * @return list<VaultReader> the people still allowed, oldest first
     */
    public function readers(AbstractUser $owner): array
    {
        return $this->active(['owner' => $owner]);
    }

    /**
     * @return list<VaultReader> the people who let this one read
     */
    public function owners(AbstractUser $reader): array
    {
        return $this->active(['reader' => $reader]);
    }

    /**
     * @return list<string> ids of the people whose permission is over
     */
    private function ended(AbstractUser $owner): array
    {
        $now = $this->clock->now();
        $ended = array_filter(
            $this->entityManager->getRepository(VaultReader::class)->findBy(['owner' => $owner], ['id' => 'ASC']),
            static fn (VaultReader $reader): bool => !$reader->isActive($now),
        );

        return array_values(array_map(static fn (VaultReader $reader): string => $reader->getReader()->getId()->toRfc4122(), $ended));
    }

    /**
     * @param array{owner?: AbstractUser, reader?: AbstractUser} $criteria
     *
     * @return list<VaultReader>
     */
    private function active(array $criteria): array
    {
        $now = $this->clock->now();

        // Both people in the same query: their addresses are shown
        $builder = $this->entityManager->createQueryBuilder()
            ->select('r', 'o', 'p')
            ->from(VaultReader::class, 'r')
            ->join('r.owner', 'o')
            ->join('r.reader', 'p')
            ->orderBy('r.id');
        foreach ($criteria as $field => $user) {
            $builder->andWhere('r.' . $field . ' = :' . $field)->setParameter($field, $user->getId(), UuidType::NAME);
        }
        /** @var list<VaultReader> $readers */
        $readers = $builder->getQuery()->getResult();

        return array_values(array_filter(
            $readers,
            static fn (VaultReader $reader): bool => $reader->isActive($now),
        ));
    }

    private function forget(AbstractUser $owner, AbstractUser $reader): void
    {
        foreach ([VaultReader::class, VaultKey::class] as $class) {
            foreach ($this->entityManager->getRepository($class)->findBy(['owner' => $owner, 'reader' => $reader]) as $entity) {
                $this->entityManager->remove($entity);
            }
        }
        // Doctrine inserts before it deletes: the same pair may come back
        $this->entityManager->flush();
    }

    private function vault(AbstractUser $user): Vault
    {
        return $this->find($user) ?? throw new VaultException('', 'core.vault.missing');
    }

    private function byCode(AbstractUser $owner, string $code): Vault
    {
        $code = preg_replace('/[^A-Z2-7]/', '', strtoupper(substr($code, 0, 100))) ?? '';
        $vault = '' === $code ? null : $this->entityManager->getRepository(Vault::class)->findOneBy(['code' => $code]);
        if (!$vault instanceof Vault || !$vault->getUser()->isEnabled() || $vault->getUser()->getId()->equals($owner->getId())) {
            throw new VaultException('code', 'core.vault.unknown_code');
        }

        return $vault;
    }

    /**
     * The end of the day given, null for no end.
     */
    private function until(mixed $value): ?\DateTimeImmutable
    {
        if (null === $value || '' === $value) {
            return null;
        }
        $date = \is_string($value) ? \DateTimeImmutable::createFromFormat('!Y-m-d', $value, new \DateTimeZone('UTC')) : false;
        if (false === $date || $date->format('Y-m-d') !== $value || $date->modify('+1 day') <= $this->clock->now()) {
            throw new VaultException('until', 'core.vault.past');
        }

        return $date->modify('+1 day');
    }

    /**
     * First 125 bits of the SHA-256 of the key, in base32: the same as codeOf() in crypto.js.
     */
    private static function codeOf(string $publicKey): string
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
    private static function blob(mixed $value, string $field): array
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
    private static function key(mixed $value, string $field): array
    {
        $id = \is_array($value) ? $value['id'] ?? null : null;
        if (!\is_array($value) || !\is_string($id) || !Uuid::isValid($id)) {
            throw new VaultException($field, 'core.vault.malformed');
        }

        return [Uuid::fromString($id), self::wrapped($value['wrapped'] ?? null, $field)];
    }

    private static function wrapped(mixed $value, string $field): string
    {
        if (!\is_string($value) || 1 !== preg_match('/^(?:[\w-]{16}\.[\w-]{22,200}|[\w-]{500,1000})$/D', $value)) {
            throw new VaultException($field, 'core.vault.malformed');
        }

        return $value;
    }

    private static function encoded(mixed $value, string $field, int $min, int $max): string
    {
        if (!\is_string($value) || \strlen($value) < $min || \strlen($value) > $max || 1 !== preg_match('/^[\w-]+$/D', $value)) {
            throw new VaultException($field, 'core.vault.malformed');
        }

        return $value;
    }
}

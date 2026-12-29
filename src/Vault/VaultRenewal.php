<?php

declare(strict_types=1);

namespace CrudKit\Bundle\Vault;

use CrudKit\Bundle\Entity\User\AbstractUser;
use CrudKit\Bundle\Entity\Vault\Vault;
use CrudKit\Bundle\Entity\Vault\VaultKey;
use CrudKit\Bundle\Entity\Vault\VaultReader;
use CrudKit\Bundle\Validator\Vault\Sealed;
use Doctrine\DBAL\LockMode;
use Doctrine\DBAL\Types\ConversionException;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Mapping\ClassMetadata;
use Psr\Clock\ClockInterface;
use Symfony\Component\Uid\Uuid;
use Symfony\Component\Validator\Constraint;
use Symfony\Component\Validator\Mapping\ClassMetadataInterface;
use Symfony\Component\Validator\Mapping\PropertyMetadataInterface;
use Symfony\Component\Validator\Validator\ValidatorInterface;

/**
 * Changes every key of a vault, when the former ones may be known. The browser makes the new ones,
 * then seals again what it can open. The former keys stay, wrapped by the new secrets, until no
 * value needs them: cut in the middle, nothing is lost and it can go on later.
 */
final class VaultRenewal
{
    private const int BATCH = 100;
    /** Values of an answer, in characters: the browser sends as much back */
    private const int MAX_CHARS = 500_000;
    /** "s1.<owner>." then the id of the key */
    private const int OWNER_LENGTH = 40;
    private const int KEY_LENGTH = 36;

    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly VaultManager $vaults,
        private readonly ClockInterface $clock,
        private readonly ValidatorInterface $validator,
    ) {
    }

    /**
     * New secrets, and the former keys wrapped by them. Every access ends: those given, and those
     * received, since their keys were wrapped for the former pair.
     *
     * @param array<mixed> $data {public_key, private_key, recovery_key, key: {id, wrapped}, keys: [{id, wrapped}]}
     *
     * @throws VaultException
     */
    public function renew(AbstractUser $user, array $data): void
    {
        $publicKey = VaultPayload::encoded($data['public_key'] ?? null, 'public_key', 500, 1000);
        $privateKey = VaultPayload::blob($data['private_key'] ?? null, 'private_key');
        $recoveryKey = VaultPayload::blob($data['recovery_key'] ?? null, 'recovery_key');
        [$current, $wrapped] = VaultPayload::key($data['key'] ?? null, 'key');

        $this->entityManager->wrapInTransaction(function () use ($user, $data, $publicKey, $privateKey, $recoveryKey, $current, $wrapped): void {
            $vault = $this->locked($user);
            $keys = $this->vaults->allOf($user, $data['keys'] ?? null);
            if ($publicKey === $vault->getPublicKey() || isset($keys[$current->toRfc4122()])) {
                throw new VaultException('key', 'core.vault.not_new');
            }

            $readers = $this->entityManager->getRepository(VaultReader::class);
            $wrappings = $this->entityManager->getRepository(VaultKey::class);
            foreach ([...$readers->findBy(['owner' => $user]), ...$wrappings->findBy(['owner' => $user]), ...$wrappings->findBy(['reader' => $user])] as $entity) {
                $this->entityManager->remove($entity);
            }
            // The former private key opened theirs: their browser changes them before it seals again
            foreach ($readers->findBy(['reader' => $user]) as $permission) {
                $permission->end($this->clock->now());
            }
            // Doctrine inserts before it deletes, and the same keys come back
            $this->entityManager->flush();

            $vault->renew($publicKey, VaultPayload::codeOf($publicKey), $privateKey, $recoveryKey, $current);
            foreach ([$current->toRfc4122() => $wrapped] + $keys as $id => $value) {
                $this->entityManager->persist(new VaultKey($user, $user, Uuid::fromString($id), $value));
            }
        });
    }

    /**
     * Saves values sealed again, and gives the next ones under a former key. At the end, the
     * former keys that no value needs are gone; "left" counts the values that still need one.
     *
     * @return array{values: list<array{id: string, value: string}>, after: string|null, left: int}
     *
     * @throws VaultException
     */
    public function reseal(AbstractUser $user, mixed $values, mixed $after): array
    {
        if (!\is_array($values) || !array_is_list($values) || \count($values) > self::BATCH || (null !== $after && !\is_string($after))) {
            throw new VaultException('values', 'core.vault.malformed');
        }
        $fields = $this->fields();

        return $this->entityManager->wrapInTransaction(function () use ($user, $values, $after, $fields): array {
            $current = $this->locked($user)->getCurrentKey()->toRfc4122();
            foreach ($values as $value) {
                $this->save($user, $current, $value, $fields);
            }

            $former = array_values(array_diff(array_column($this->vaults->keys($user, $user), 'id'), [$current]));
            $next = [] === $former ? [] : $this->next($user, $former, $after, $fields);

            return [] !== $next
                ? ['values' => $next, 'after' => array_last($next)['id'], 'left' => \count($next)]
                : ['values' => [], 'after' => null, 'left' => $this->dropUnused($user, $former, $fields)];
        });
    }

    /**
     * The value is named by its beginning, up to its random vector: nothing is written over a
     * value that changed meanwhile, nor over one of somebody else. The same text has the same
     * length once sealed: this call cannot be used to store something else.
     *
     * @param array<string, array{ClassMetadata<object>, string}> $fields
     */
    private function save(AbstractUser $user, string $current, mixed $value, array $fields): void
    {
        [$metadata, $field, $id] = $this->target(\is_array($value) ? $value['id'] ?? null : null, $fields);
        $from = \is_array($value) ? $value['from'] ?? null : null;
        $to = \is_array($value) ? $value['to'] ?? null : null;
        $sealed = SealedValue::parse($to);
        if (!\is_string($to) || !$sealed instanceof SealedValue || $sealed->owner !== $user->getId()->toRfc4122() || $sealed->key !== $current) {
            throw new VaultException('values', 'core.vault.stale');
        }
        if (!\is_string($from) || !str_starts_with($from, self::prefix($user)) || 1 !== preg_match('/^s1\.[0-9a-f-]{36}\.[0-9a-f-]{36}\.[\w-]{16}\.$/D', $from)) {
            throw new VaultException('values', 'core.vault.malformed');
        }

        $identifier = $metadata->getSingleIdentifierFieldName();
        $update = 'UPDATE %s e SET e.%s = :to WHERE e.%s = :id AND SUBSTRING(e.%2$s, 1, %d) = :from AND LENGTH(e.%2$s) = :length';
        $this->entityManager->createQuery(\sprintf($update, $metadata->getName(), $field, $identifier, \strlen($from)))
            ->setParameter('to', $to, Types::TEXT)
            ->setParameter('id', $id, $metadata->getTypeOfField($identifier))
            ->setParameter('from', $from)
            ->setParameter('length', \strlen($to))
            ->execute();
    }

    /**
     * @param list<string>                                        $former
     * @param array<string, array{ClassMetadata<object>, string}> $fields
     *
     * @return list<array{id: string, value: string}>
     */
    private function next(AbstractUser $user, array $former, ?string $after, array $fields): array
    {
        $last = null;
        if (null !== $after) {
            [$metadata, , $last] = $this->target($after, $fields);
            // The fields before this one are done
            $fields = \array_slice($fields, (int) array_search(explode('.', $after, 2)[0], array_keys($fields), true));
        }

        $values = [];
        $length = 0;
        foreach ($fields as $name => [$metadata, $field]) {
            $identifier = $metadata->getSingleIdentifierFieldName();
            $query = $this->entityManager->createQueryBuilder()
                ->select('e.' . $identifier . ' AS id', 'e.' . $field . ' AS value')
                ->from($metadata->getName(), 'e')
                ->where(\sprintf('SUBSTRING(e.%s, 1, %d) = :prefix', $field, self::OWNER_LENGTH))
                ->andWhere(\sprintf('SUBSTRING(e.%s, %d, %d) IN (:former)', $field, self::OWNER_LENGTH + 1, self::KEY_LENGTH))
                ->setParameter('prefix', self::prefix($user))
                ->setParameter('former', $former)
                ->orderBy('e.' . $identifier)
                ->setMaxResults(self::BATCH - \count($values));
            if (null !== $last) {
                $query->andWhere('e.' . $identifier . ' > :last')->setParameter('last', $last, $metadata->getTypeOfField($identifier));
                $last = null;
            }
            /** @var list<array{id: int|string|\Stringable, value: string}> $rows */
            $rows = $query->getQuery()->getScalarResult();
            foreach ($rows as ['id' => $id, 'value' => $value]) {
                $length += \strlen($value);
                if ([] !== $values && $length > self::MAX_CHARS) {
                    return $values;
                }
                $values[] = ['id' => $name . '.' . $id, 'value' => $value];
            }
            if (\count($values) >= self::BATCH) {
                return $values;
            }
        }

        return $values;
    }

    /**
     * Counted in the whole database just before: a key dropped too soon loses what it sealed.
     *
     * @param list<string>                                        $former
     * @param array<string, array{ClassMetadata<object>, string}> $fields
     */
    private function dropUnused(AbstractUser $user, array $former, array $fields): int
    {
        if ([] === $former) {
            return 0;
        }

        $used = [];
        foreach ($fields as [$metadata, $field]) {
            /** @var list<array{key: string, total: int}> $rows */
            $rows = $this->entityManager->createQueryBuilder()
                ->select(\sprintf('SUBSTRING(e.%s, %d, %d) AS key', $field, self::OWNER_LENGTH + 1, self::KEY_LENGTH), 'COUNT(e) AS total')
                ->from($metadata->getName(), 'e')
                ->where(\sprintf('SUBSTRING(e.%s, 1, %d) = :prefix', $field, self::OWNER_LENGTH))
                ->setParameter('prefix', self::prefix($user))
                ->groupBy('key')
                ->getQuery()
                ->getScalarResult();
            foreach ($rows as ['key' => $key, 'total' => $total]) {
                $used[$key] = ($used[$key] ?? 0) + (int) $total;
            }
        }
        foreach ($this->entityManager->getRepository(VaultKey::class)->findBy(['owner' => $user]) as $key) {
            $id = $key->getKey()->toRfc4122();
            if (\in_array($id, $former, true) && !isset($used[$id])) {
                $this->entityManager->remove($key);
            }
        }

        return array_sum(array_intersect_key($used, array_flip($former)));
    }

    /**
     * Every #[Sealed] column of the application, by a name that tells nothing of the database.
     * From the metadata of the validator, which are cached.
     *
     * @return array<string, array{ClassMetadata<object>, string}>
     */
    private function fields(): array
    {
        $fields = [];
        foreach ($this->entityManager->getMetadataFactory()->getAllMetadata() as $metadata) {
            if ($metadata->isMappedSuperclass || $metadata->isEmbeddedClass) {
                continue;
            }
            foreach ($metadata->fieldMappings as $field => $mapping) {
                // An inherited column belongs to the table of the parent entity
                if (null === $mapping->inherited && $this->isSealed($mapping->originalClass ?? $metadata->getName(), $mapping->originalField ?? $field)) {
                    $fields[substr(hash('sha256', $metadata->getName() . '::' . $field), 0, 16)] = [$metadata, $field];
                }
            }
        }
        ksort($fields);

        return $fields;
    }

    private function isSealed(string $class, string $property): bool
    {
        $metadata = $this->validator->getMetadataFor($class);
        if (!$metadata instanceof ClassMetadataInterface) {
            return false;
        }

        return array_any(
            $metadata->getPropertyMetadata($property),
            static fn (PropertyMetadataInterface $member): bool => array_any($member->getConstraints(), static fn (Constraint $constraint): bool => $constraint instanceof Sealed),
        );
    }

    /**
     * @param array<string, array{ClassMetadata<object>, string}> $fields
     *
     * @return array{ClassMetadata<object>, string, mixed} the entity, its field and the id of the item
     */
    private function target(mixed $reference, array $fields): array
    {
        $name = \is_string($reference) ? strstr($reference, '.', true) : false;
        $id = \is_string($reference) ? substr($reference, \strlen((string) $name) + 1) : '';
        [$metadata, $field] = $fields[(string) $name] ?? throw new VaultException('values', 'core.vault.malformed');
        $type = (string) $metadata->getTypeOfField($metadata->getSingleIdentifierFieldName());
        if (\in_array($type, [Types::INTEGER, Types::BIGINT, Types::SMALLINT], true)) {
            return [$metadata, $field, ctype_digit($id) && \strlen($id) < 19 ? $id : throw new VaultException('values', 'core.vault.malformed')];
        }

        $connection = $this->entityManager->getConnection();
        try {
            return [$metadata, $field, $connection->getConfiguration()->getTypeProvider()->get($type)->convertToPHPValue($id, $connection->getDatabasePlatform())];
        } catch (ConversionException) {
            throw new VaultException('values', 'core.vault.malformed');
        }
    }

    /**
     * One change at a time, from one device.
     */
    private function locked(AbstractUser $user): Vault
    {
        $vault = $this->vaults->find($user) ?? throw new VaultException('', 'core.vault.missing');
        $this->entityManager->refresh($vault, LockMode::PESSIMISTIC_WRITE);

        return $vault;
    }

    private static function prefix(AbstractUser $user): string
    {
        return 's1.' . $user->getId()->toRfc4122() . '.';
    }
}

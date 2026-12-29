<?php

declare(strict_types=1);

namespace CrudKit\Bundle\Audit;

use CrudKit\Bundle\Entity\Audit\AuditEntry;
use CrudKit\Bundle\Entity\User\AbstractUser;
use CrudKit\Bundle\User\EmailIndex;
use CrudKit\Bundle\User\UserLookup;
use Doctrine\DBAL\ParameterType;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bridge\Doctrine\Types\UuidType;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;
use Symfony\Component\Security\Core\Authentication\Token\SwitchUserToken;
use Symfony\Component\Security\Core\User\UserInterface;
use Symfony\Component\Uid\Uuid;

/**
 * Writes lines of the activity log: one parameterized INSERT for many lines, outside the unit
 * of work (it runs after a flush, and a flush there would start another one).
 */
final class AuditLogger
{
    private const int CHUNK = 200;

    /** Field of AuditEntry => DBAL type of its value */
    private const array COLUMNS = [
        'id' => UuidType::NAME,
        'occurredAt' => Types::DATETIME_IMMUTABLE,
        'action' => ParameterType::STRING,
        'actor' => ParameterType::STRING,
        'actingAs' => ParameterType::STRING,
        'entityType' => ParameterType::STRING,
        'entityId' => ParameterType::STRING,
        'entityLabel' => ParameterType::STRING,
        'changes' => Types::JSON,
        'ip' => ParameterType::STRING,
    ];

    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly TokenStorageInterface $tokenStorage,
        private readonly RequestStack $requestStack,
        private readonly EmailIndex $index,
        private readonly UserLookup $lookup,
    ) {
    }

    public function log(AuditRecord ...$records): void
    {
        if ([] === $records) {
            return;
        }

        $connection = $this->entityManager->getConnection();
        $platform = $connection->getDatabasePlatform();
        $metadata = $this->entityManager->getClassMetadata(AuditEntry::class);
        $quote = $this->entityManager->getConfiguration()->getQuoteStrategy();
        $columns = array_map(static fn (string $field): string => $quote->getColumnName($field, $metadata, $platform), array_keys(self::COLUMNS));
        $head = 'INSERT INTO ' . $quote->getTableName($metadata, $platform) . ' (' . implode(', ', $columns) . ') VALUES ';
        $row = '(' . implode(', ', array_fill(0, \count(self::COLUMNS), '?')) . ')';

        $token = $this->tokenStorage->getToken();
        // The author is the real person, even in the account of someone else
        $actingAs = $token instanceof SwitchUserToken ? $this->identity($token->getUser()) : null;
        $actor = $this->identity(($token instanceof SwitchUserToken ? $token->getOriginalToken() : $token)?->getUser());
        // With encrypted users, a line must not lead to a person without the key
        $opaque = $this->index->isEnabled();
        $ip = $opaque ? null : $this->requestStack->getMainRequest()?->getClientIp();
        $now = new \DateTimeImmutable();

        foreach (array_chunk($records, self::CHUNK) as $chunk) {
            $params = [];
            $types = [];
            foreach ($chunk as $record) {
                array_push(
                    $params,
                    Uuid::v7(),
                    $now,
                    $record->action->value,
                    self::cut(null === $record->actor ? $actor : $this->identity($record->actor), AuditEntry::ACTOR_LENGTH),
                    null === $record->actor ? self::cut($actingAs, AuditEntry::ACTOR_LENGTH) : null,
                    $record->entityType,
                    self::cut($record->entityId, 64),
                    $opaque ? null : self::cut($record->entityLabel, AuditEntry::LABEL_LENGTH),
                    $record->changes,
                    $ip,
                );
                array_push($types, ...array_values(self::COLUMNS));
            }
            $connection->executeStatement($head . implode(', ', array_fill(0, \count($chunk), $row)), $params, $types);
        }
    }

    /**
     * The address of the person, or their id with encrypted users: an address typed at a failed
     * login then becomes the id of its account, or nothing.
     */
    private function identity(UserInterface|string|null $actor): ?string
    {
        // Not an address: often a password typed in the wrong field
        if (\is_string($actor) && !str_contains($actor, '@')) {
            $actor = '';
        }
        if ($this->index->isEnabled() && \is_string($actor)) {
            $actor = '' === $actor ? null : $this->lookup->byEmail($actor);
        }

        return match (true) {
            $actor instanceof AbstractUser => $this->index->isEnabled() ? $actor->getId()->toRfc4122() : $actor->getEmail(),
            $actor instanceof UserInterface => $actor->getUserIdentifier(),
            default => $actor,
        };
    }

    private static function cut(?string $value, int $length): ?string
    {
        return null === $value ? null : mb_substr($value, 0, $length);
    }
}

<?php

declare(strict_types=1);

namespace CrudKit\Bundle\EventListener\Audit;

use CrudKit\Bundle\Audit\AuditAction;
use CrudKit\Bundle\Audit\AuditLogger;
use CrudKit\Bundle\Audit\AuditRecord;
use CrudKit\Bundle\Entity\User\AbstractUser;
use CrudKit\Bundle\Resource\ItemOwnership;
use Doctrine\Bundle\DoctrineBundle\Attribute\AsDoctrineListener;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Event\OnFlushEventArgs;
use Doctrine\ORM\Event\PostFlushEventArgs;
use Doctrine\ORM\Events;
use Doctrine\ORM\PersistentCollection;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Security\Core\User\UserInterface;
use Symfony\Component\Uid\AbstractUid;
use Symfony\Contracts\Service\ResetInterface;

/**
 * Creations, changes and deletions of the audited entities (compiled by AuditPass), noted when
 * the flush starts, written once it succeeded: the ids of new items are known by then. A
 * deletion keeps the last values; a #[Sensitive] property only says it changed.
 */
#[AsDoctrineListener(event: Events::onFlush)]
#[AsDoctrineListener(event: Events::postFlush)]
final class AuditListener implements ResetInterface
{
    private const int MAX_TEXT = 500;
    private const int MAX_ITEMS = 50;

    /** @var array<int, array{entity: object, record: AuditRecord}> by object id */
    private array $pending = [];

    /**
     * @param array<string, array{type: string, sensitive: list<string>}> $audited entity class => name in the log, sensitive properties
     */
    public function __construct(
        private readonly AuditLogger $logger,
        private readonly ItemOwnership $ownership,
        private readonly array $audited = [],
        #[Autowire(param: 'crud_kit.encryption.enabled')]
        private readonly bool $opaque = false,
    ) {
    }

    public function onFlush(OnFlushEventArgs $args): void
    {
        if ([] === $this->audited) {
            return;
        }

        $manager = $args->getObjectManager();
        $unitOfWork = $manager->getUnitOfWork();

        foreach ($unitOfWork->getScheduledEntityInsertions() as $entity) {
            $this->note($manager, $entity, AuditAction::Create, $unitOfWork->getEntityChangeSet($entity));
        }
        foreach ($unitOfWork->getScheduledEntityUpdates() as $entity) {
            $this->note($manager, $entity, AuditAction::Update, $unitOfWork->getEntityChangeSet($entity));
        }
        foreach ($unitOfWork->getScheduledEntityDeletions() as $entity) {
            // Copy the last values only of the entities that are audited
            if (!isset($this->audited[$manager->getClassMetadata($entity::class)->getName()])) {
                continue;
            }
            $last = [];
            foreach ($unitOfWork->getOriginalEntityData($entity) as $field => $value) {
                if (!$value instanceof Collection) {
                    $last[$field] = [$value, null];
                }
            }
            $this->note($manager, $entity, AuditAction::Delete, $last);
        }

        foreach ($unitOfWork->getScheduledCollectionUpdates() as $collection) {
            $this->noteCollection($manager, $collection, $collection->getInsertDiff(), $collection->getDeleteDiff());
        }
        foreach ($unitOfWork->getScheduledCollectionDeletions() as $collection) {
            $this->noteCollection($manager, $collection, [], $collection->getSnapshot());
        }
    }

    public function postFlush(PostFlushEventArgs $args): void
    {
        if ([] === $this->pending) {
            return;
        }
        $pending = $this->pending;
        $this->pending = [];

        $manager = $args->getObjectManager();
        $records = [];
        foreach ($pending as ['entity' => $entity, 'record' => $record]) {
            // New items have their id now
            $records[] = null !== $record->entityId
                ? $record
                : new AuditRecord($record->action, $record->entityType, $this->id($manager, $entity), $record->entityLabel, $record->changes);
        }
        $this->logger->log(...$records);
    }

    public function reset(): void
    {
        $this->pending = [];
    }

    /**
     * @param array<string, array{mixed, mixed}|PersistentCollection<array-key, object>> $changeSet field => [old, new]
     */
    private function note(EntityManagerInterface $manager, object $entity, AuditAction $action, array $changeSet): void
    {
        $class = $manager->getClassMetadata($entity::class)->getName();
        $audited = $this->audited[$class] ?? null;
        if (null === $audited) {
            return;
        }

        $changes = [];
        foreach ($changeSet as $field => $change) {
            if (!\is_array($change)) {
                continue;
            }
            if (\in_array(explode('.', $field)[0], $audited['sensitive'], true)) {
                $changes[$field] = ['masked' => true];
                continue;
            }
            [$old, $new] = $change;
            $changes[$field] = match ($action) {
                AuditAction::Create => ['new' => $this->value($manager, $new)],
                AuditAction::Delete => ['old' => $this->value($manager, $old)],
                default => ['old' => $this->value($manager, $old), 'new' => $this->value($manager, $new)],
            };
        }
        if (AuditAction::Update === $action && [] === $changes) {
            return;
        }

        $id = AuditAction::Create === $action ? null : $this->id($manager, $entity);
        $this->pending[spl_object_id($entity)] = ['entity' => $entity, 'record' => new AuditRecord($action, $audited['type'], $id, $this->label($entity), $changes)];
    }

    /**
     * Added and removed items of a to-many association, joined to the line of its owner.
     *
     * @param PersistentCollection<array-key, object> $collection
     * @param array<array-key, mixed>                 $added
     * @param array<array-key, mixed>                 $removed
     */
    private function noteCollection(EntityManagerInterface $manager, PersistentCollection $collection, array $added, array $removed): void
    {
        $owner = $collection->getOwner();
        if (null === $owner || ([] === $added && [] === $removed)) {
            return;
        }
        $key = spl_object_id($owner);
        if (!isset($this->pending[$key])) {
            $class = $manager->getClassMetadata($owner::class)->getName();
            $audited = $this->audited[$class] ?? null;
            if (null === $audited) {
                return;
            }
            $this->pending[$key] = ['entity' => $owner, 'record' => new AuditRecord(AuditAction::Update, $audited['type'], $this->id($manager, $owner), $this->label($owner), [])];
        }
        $record = $this->pending[$key]['record'];
        if (AuditAction::Delete === $record->action) {
            return;
        }

        $changes = $record->changes ?? [];
        $field = $collection->getMapping()->fieldName;
        $sensitive = $this->audited[$manager->getClassMetadata($owner::class)->getName()]['sensitive'] ?? [];
        $changes[$field] = \in_array($field, $sensitive, true) ? ['masked' => true] : [
            'added' => array_values(array_map(fn (mixed $item): mixed => $this->value($manager, $item), \array_slice($added, 0, self::MAX_ITEMS))),
            'removed' => array_values(array_map(fn (mixed $item): mixed => $this->value($manager, $item), \array_slice($removed, 0, self::MAX_ITEMS))),
        ];
        $this->pending[$key]['record'] = new AuditRecord($record->action, $record->entityType, $record->entityId, $record->entityLabel, $changes);
    }

    /**
     * A value the log can store as JSON and show as it was.
     */
    private function value(EntityManagerInterface $manager, mixed $value): mixed
    {
        return match (true) {
            null === $value, \is_bool($value), \is_int($value), \is_float($value) => $value,
            \is_string($value) => self::cut($value),
            $value instanceof \DateTimeInterface => $value->format('Y-m-d H:i:s'),
            $value instanceof \BackedEnum => $value->value,
            $value instanceof \UnitEnum => $value->name,
            // The name of an item someone keeps for themselves
            \is_object($value) && $this->ownership->isOwned($value::class) => '#' . ($this->id($manager, $value) ?? '?'),
            \is_array($value) => array_map(fn (mixed $item): mixed => $this->value($manager, $item), \array_slice($value, 0, self::MAX_ITEMS, true)),
            // With encrypted users, the name of an item may be that of a person
            $value instanceof \Stringable && (!$this->opaque || $value instanceof AbstractUid) => self::cut((string) $value),
            \is_object($value) && !$manager->getMetadataFactory()->isTransient($value::class) => '#' . ($this->id($manager, $value) ?? '?'),
            default => get_debug_type($value),
        };
    }

    private function id(EntityManagerInterface $manager, object $entity): ?string
    {
        $values = $manager->getUnitOfWork()->isInIdentityMap($entity) || $manager->getUnitOfWork()->isScheduledForDelete($entity)
            ? $manager->getUnitOfWork()->getEntityIdentifier($entity)
            : $manager->getClassMetadata($entity::class)->getIdentifierValues($entity);
        $parts = [];
        foreach ($values as $value) {
            if (\is_scalar($value) || $value instanceof \Stringable) {
                $parts[] = (string) $value;
            }
        }

        return [] === $parts ? null : implode('-', $parts);
    }

    private function label(object $entity): ?string
    {
        return match (true) {
            $this->ownership->isOwned($entity::class) => null,
            $entity instanceof \Stringable => self::cut((string) $entity),
            $entity instanceof AbstractUser => self::cut($entity->getEmail()),
            $entity instanceof UserInterface => self::cut($entity->getUserIdentifier()),
            default => null,
        };
    }

    private static function cut(string $value): string
    {
        return mb_strlen($value) > self::MAX_TEXT ? mb_substr($value, 0, self::MAX_TEXT) . '…' : $value;
    }
}

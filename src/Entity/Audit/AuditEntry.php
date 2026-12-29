<?php

declare(strict_types=1);

namespace CrudKit\Bundle\Entity\Audit;

use CrudKit\Bundle\Audit\AuditAction;
use CrudKit\Bundle\Resource\Attribute\Filter;
use CrudKit\Bundle\Resource\Attribute\Searchable;
use CrudKit\Bundle\Resource\Attribute\Sortable;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Types\UuidType;
use Symfony\Component\Uid\Uuid;

/**
 * One line of the activity log. Written by AuditLogger with plain SQL, never changed afterwards
 * (read-only for Doctrine). The author and the item are copied, not linked: the line outlives
 * them.
 */
#[ORM\Entity(readOnly: true)]
#[ORM\Table(name: 'core_audit_log')]
#[ORM\Index(name: 'core_audit_log_occurred_at', fields: ['occurredAt'])]
#[ORM\Index(name: 'core_audit_log_action', fields: ['action'])]
#[ORM\Index(name: 'core_audit_log_actor', fields: ['actor'])]
#[ORM\Index(name: 'core_audit_log_entity', fields: ['entityType', 'entityId'])]
class AuditEntry implements \Stringable
{
    public const int ACTOR_LENGTH = 180;
    public const int LABEL_LENGTH = 255;

    #[ORM\Id]
    #[ORM\Column(type: UuidType::NAME)]
    private Uuid $id;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE)]
    #[Sortable]
    #[Filter]
    private \DateTimeImmutable $occurredAt;

    #[ORM\Column(length: 20, enumType: AuditAction::class)]
    #[Filter(multiple: true)]
    private AuditAction $action;

    /** User identifier at the time; the attempted one for a failed login; null from the console */
    #[ORM\Column(length: self::ACTOR_LENGTH, nullable: true)]
    #[Searchable]
    #[Sortable]
    #[Filter]
    private ?string $actor = null;

    /** The account the author was using, during an impersonation */
    #[ORM\Column(length: self::ACTOR_LENGTH, nullable: true)]
    private ?string $actingAs = null;

    /** Resource name of the item ("product"), or the entity name for the core ones ("role") */
    #[ORM\Column(length: 60, nullable: true)]
    #[Filter]
    private ?string $entityType = null;

    #[ORM\Column(length: 64, nullable: true)]
    #[Searchable]
    private ?string $entityId = null;

    #[ORM\Column(length: self::LABEL_LENGTH, nullable: true)]
    #[Searchable]
    private ?string $entityLabel = null;

    /** @var array<string, array{old?: mixed, new?: mixed, added?: list<mixed>, removed?: list<mixed>, masked?: true}>|null */
    #[ORM\Column(type: Types::JSON, nullable: true)]
    private ?array $changes = null;

    #[ORM\Column(length: 45, nullable: true)]
    private ?string $ip = null;

    private function __construct()
    {
        $this->id = Uuid::v7();
        $this->occurredAt = new \DateTimeImmutable();
        $this->action = AuditAction::Update;
    }

    public function getId(): Uuid
    {
        return $this->id;
    }

    public function getOccurredAt(): \DateTimeImmutable
    {
        return $this->occurredAt;
    }

    public function getAction(): AuditAction
    {
        return $this->action;
    }

    public function getActor(): ?string
    {
        return $this->actor;
    }

    public function getActingAs(): ?string
    {
        return $this->actingAs;
    }

    public function getEntityType(): ?string
    {
        return $this->entityType;
    }

    public function getEntityId(): ?string
    {
        return $this->entityId;
    }

    public function getEntityLabel(): ?string
    {
        return $this->entityLabel;
    }

    /**
     * @return array<string, array{old?: mixed, new?: mixed, added?: list<mixed>, removed?: list<mixed>, masked?: true}>
     */
    public function getChanges(): array
    {
        return $this->changes ?? [];
    }

    public function getIp(): ?string
    {
        return $this->ip;
    }

    public function __toString(): string
    {
        return $this->action->value . ' ' . ($this->entityLabel ?? $this->entityType ?? $this->actor ?? '');
    }
}

<?php

declare(strict_types=1);

namespace CrudKit\Bundle\Audit;

use CrudKit\Bundle\Entity\User\AbstractUser;

/**
 * A line to write in the activity log. The author, when not given, is the current user.
 */
final readonly class AuditRecord
{
    /**
     * @param array<string, array{old?: mixed, new?: mixed, added?: list<mixed>, removed?: list<mixed>, masked?: true}>|null $changes
     */
    public function __construct(
        public AuditAction $action,
        public ?string $entityType = null,
        public ?string $entityId = null,
        public ?string $entityLabel = null,
        public ?array $changes = null,
        /** The user, or the address typed at a failed login */
        public AbstractUser|string|null $actor = null,
    ) {
    }
}

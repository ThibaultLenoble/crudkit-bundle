<?php

declare(strict_types=1);

namespace CrudKit\Bundle\Audit;

use CrudKit\Bundle\Entity\Audit\AuditEntry;
use CrudKit\Bundle\Resource\Action;
use CrudKit\Bundle\Resource\ResourceDefinition;
use CrudKit\Bundle\Resource\ResourceInterface;

/**
 * The activity log in the back-office: list and detail only, nobody may write in it. Reserved
 * to ROLE_SUPER_ADMIN until the permissions "audit_log.index" and "audit_log.show" are given
 * to other roles. Sort, search and filters: attributes of AuditEntry.
 */
final class AuditResource implements ResourceInterface
{
    public const string NAME = 'audit_log';

    public static function definition(): ResourceDefinition
    {
        return ResourceDefinition::create(self::NAME, AuditEntry::class, 'ROLE_SUPER_ADMIN')
            ->actions(Action::Index, Action::Show)
            ->listField('occurredAt')
            ->listField('action')
            ->listField('actor')
            ->listField('entityType')
            ->listField('entityLabel')
            ->showField('occurredAt')
            ->showField('action')
            ->showField('actor')
            ->showField('actingAs')
            ->showField('ip')
            ->showField('entityType')
            ->showField('entityId')
            ->showField('entityLabel')
            // Its own table in the page, plain JSON in the API
            ->showField('changes')
            ->sortBy('occurredAt', 'desc')
            ->perPage(25)
            ->template(Action::Show, '@CrudKit/audit/show.html.twig')
            ->menu('administration', 90, 'history')
            ->audit(false);
    }
}

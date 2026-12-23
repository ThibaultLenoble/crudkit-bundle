<?php

declare(strict_types=1);

namespace Tlenoble\CoreBundle\Access;

use Doctrine\Bundle\DoctrineBundle\Attribute\AsDoctrineListener;
use Doctrine\ORM\Event\OnFlushEventArgs;
use Doctrine\ORM\Events;
use Tlenoble\CoreBundle\Entity\Access\Permission;
use Tlenoble\CoreBundle\Entity\Access\Role;

/**
 * Drops the cached roles and permissions after any flush that changed one.
 */
#[AsDoctrineListener(event: Events::onFlush)]
#[AsDoctrineListener(event: Events::postFlush)]
final class SecurityModelInvalidator
{
    private bool $changed = false;

    public function __construct(
        private readonly SecurityModel $model,
    ) {
    }

    public function onFlush(OnFlushEventArgs $args): void
    {
        $unitOfWork = $args->getObjectManager()->getUnitOfWork();
        $entities = [
            ...$unitOfWork->getScheduledEntityInsertions(),
            ...$unitOfWork->getScheduledEntityUpdates(),
            ...$unitOfWork->getScheduledEntityDeletions(),
        ];
        foreach ($entities as $entity) {
            if ($entity instanceof Role || $entity instanceof Permission) {
                $this->changed = true;
            }
        }
    }

    public function postFlush(): void
    {
        if ($this->changed) {
            $this->changed = false;
            $this->model->invalidate();
        }
    }
}

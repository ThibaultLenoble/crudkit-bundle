<?php

declare(strict_types=1);

namespace CrudKit\Bundle\EventListener\User;

use CrudKit\Bundle\Entity\User\AbstractUser;
use CrudKit\Bundle\User\EmailIndex;
use Doctrine\Bundle\DoctrineBundle\Attribute\AsDoctrineListener;
use Doctrine\ORM\Event\LoadClassMetadataEventArgs;
use Doctrine\ORM\Event\OnFlushEventArgs;
use Doctrine\ORM\Events;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\Security\Http\Event\LoginSuccessEvent;
use Symfony\Component\Security\Http\SecurityRequestAttributes;

/**
 * Encrypted columns of the users (crud_kit.encryption). The mapping is changed here, not with
 * #[Encrypted] on AbstractUser: an application may use the attribute for itself only.
 */
#[AsDoctrineListener(event: Events::loadClassMetadata)]
#[AsDoctrineListener(event: Events::onFlush)]
final class EncryptedUserListener
{
    /** Doctrine type declared by the bundle in key_management.doctrine_dbal.types */
    public const string TYPE = 'crud_kit_encrypted';

    public function __construct(
        private readonly EmailIndex $index,
    ) {
    }

    public function loadClassMetadata(LoadClassMetadataEventArgs $args): void
    {
        $metadata = $args->getClassMetadata();
        // The class of the application inherits this mapping
        if (!$this->index->isEnabled() || AbstractUser::class !== $metadata->getName()) {
            return;
        }

        // Two encryptions of an address differ: the index is what stays unique
        $metadata->getFieldMapping('email')->type = self::TYPE;
        $metadata->getFieldMapping('email')->unique = false;
        $metadata->getFieldMapping('totpSecret')->type = self::TYPE;
        // Nullable for the rows written before the encryption (core:encryption:encrypt-existing)
        $metadata->mapField(['fieldName' => 'emailIndex', 'type' => 'string', 'length' => 64, 'unique' => true, 'nullable' => true]);
    }

    public function onFlush(OnFlushEventArgs $args): void
    {
        if (!$this->index->isEnabled()) {
            return;
        }

        $manager = $args->getObjectManager();
        $unitOfWork = $manager->getUnitOfWork();
        foreach ([...$unitOfWork->getScheduledEntityInsertions(), ...$unitOfWork->getScheduledEntityUpdates()] as $entity) {
            if ($entity instanceof AbstractUser && $entity->indexEmail($this->index->of($entity->getEmail()))) {
                $unitOfWork->recomputeSingleEntityChangeSet($manager->getClassMetadata($entity::class), $entity);
            }
        }
    }

    /**
     * The login form leaves the address typed in the session, to show it again after a mistake.
     */
    #[AsEventListener]
    public function onLoginSuccess(LoginSuccessEvent $event): void
    {
        $request = $event->getRequest();
        if ($this->index->isEnabled() && $request->hasSession() && !$request->attributes->getBoolean('_stateless')) {
            $request->getSession()->remove(SecurityRequestAttributes::LAST_USERNAME);
        }
    }
}

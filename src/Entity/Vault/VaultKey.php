<?php

declare(strict_types=1);

namespace CrudKit\Bundle\Entity\Vault;

use CrudKit\Bundle\Entity\User\AbstractUser;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Types\UuidType;
use Symfony\Component\Uid\Uuid;

/**
 * A key of the data of the owner, wrapped for one person: the owner, or someone allowed to read.
 */
#[ORM\Entity]
#[ORM\Table(name: 'core_vault_key')]
#[ORM\UniqueConstraint(fields: ['owner', 'reader', 'key'])]
class VaultKey
{
    #[ORM\Id]
    #[ORM\Column(type: UuidType::NAME)]
    private Uuid $id;

    public function __construct(
        #[ORM\ManyToOne(targetEntity: AbstractUser::class)]
        #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
        private AbstractUser $owner,
        #[ORM\ManyToOne(targetEntity: AbstractUser::class)]
        #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
        private AbstractUser $reader,
        /** Written in the values it seals */
        #[ORM\Column(name: 'key_id', type: UuidType::NAME)]
        private Uuid $key,
        #[ORM\Column(type: Types::TEXT)]
        private string $wrapped,
    ) {
        $this->id = Uuid::v7();
    }

    public function getId(): Uuid
    {
        return $this->id;
    }

    public function getOwner(): AbstractUser
    {
        return $this->owner;
    }

    public function getReader(): AbstractUser
    {
        return $this->reader;
    }

    public function getKey(): Uuid
    {
        return $this->key;
    }

    public function getWrapped(): string
    {
        return $this->wrapped;
    }
}

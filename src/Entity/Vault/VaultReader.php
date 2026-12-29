<?php

declare(strict_types=1);

namespace CrudKit\Bundle\Entity\Vault;

use CrudKit\Bundle\Audit\Attribute\Sensitive;
use CrudKit\Bundle\Entity\User\AbstractUser;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Types\UuidType;
use Symfony\Component\Uid\Uuid;

/**
 * Someone the owner allowed to read their vault. Only the browser of the owner can make one: it
 * takes their keys (VaultKey).
 */
#[ORM\Entity]
#[ORM\Table(name: 'core_vault_reader')]
#[ORM\UniqueConstraint(fields: ['owner', 'reader'])]
class VaultReader
{
    #[ORM\Id]
    #[ORM\Column(type: UuidType::NAME)]
    private Uuid $id;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE)]
    private \DateTimeImmutable $createdAt;

    public function __construct(
        #[ORM\ManyToOne(targetEntity: AbstractUser::class)]
        #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
        private AbstractUser $owner,
        #[ORM\ManyToOne(targetEntity: AbstractUser::class)]
        #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
        private AbstractUser $reader,
        /** The code the owner typed, sealed for the owner: checked again before a new key is shared */
        #[ORM\Column(length: 255)]
        #[Sensitive]
        private string $proof,
        #[ORM\Column(type: Types::DATETIME_IMMUTABLE, nullable: true)]
        private ?\DateTimeImmutable $expiresAt = null,
    ) {
        $this->id = Uuid::v7();
        $this->createdAt = new \DateTimeImmutable();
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

    public function getProof(): string
    {
        return $this->proof;
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function getExpiresAt(): ?\DateTimeImmutable
    {
        return $this->expiresAt;
    }

    public function isActive(\DateTimeImmutable $now): bool
    {
        return !$this->expiresAt instanceof \DateTimeImmutable || $this->expiresAt > $now;
    }

    /**
     * Over now. The line stays, so that the browser of the owner changes the key.
     */
    public function end(\DateTimeImmutable $now): void
    {
        if ($this->isActive($now)) {
            $this->expiresAt = $now;
        }
    }
}

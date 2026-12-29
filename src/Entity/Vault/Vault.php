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
 * Keys of a person (crud_kit.vault), made by their browser. Nothing here opens anything: the
 * secrets are wrapped by a passphrase and by a recovery code that the server never receives.
 */
#[ORM\Entity]
#[ORM\Table(name: 'core_vault')]
class Vault
{
    #[ORM\Id]
    #[ORM\Column(type: UuidType::NAME)]
    private Uuid $id;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE)]
    private \DateTimeImmutable $createdAt;

    /**
     * @param array{salt: string, iterations: int, iv: string, data: string} $privateKey
     * @param array{salt: string, iterations: int, iv: string, data: string} $recoveryKey
     */
    public function __construct(
        #[ORM\OneToOne(targetEntity: AbstractUser::class)]
        #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
        private AbstractUser $user,
        #[ORM\Column(type: Types::TEXT)]
        #[Sensitive]
        private string $publicKey,
        /** Fingerprint of the public key: what the person gives to be allowed to read */
        #[ORM\Column(length: 25, unique: true)]
        #[Sensitive]
        private string $code,
        /** The secrets, wrapped by the passphrase */
        #[ORM\Column(type: Types::JSON)]
        #[Sensitive]
        private array $privateKey,
        /** The same, wrapped by the recovery code */
        #[ORM\Column(type: Types::JSON)]
        #[Sensitive]
        private array $recoveryKey,
        /** The key of what is written from now on (VaultKey::$key) */
        #[ORM\Column(type: UuidType::NAME)]
        private Uuid $currentKey,
    ) {
        $this->id = Uuid::v7();
        $this->createdAt = new \DateTimeImmutable();
    }

    /**
     * Everything new (VaultRenewal).
     *
     * @param array{salt: string, iterations: int, iv: string, data: string} $privateKey
     * @param array{salt: string, iterations: int, iv: string, data: string} $recoveryKey
     */
    public function renew(string $publicKey, string $code, array $privateKey, array $recoveryKey, Uuid $currentKey): void
    {
        $this->publicKey = $publicKey;
        $this->code = $code;
        $this->privateKey = $privateKey;
        $this->recoveryKey = $recoveryKey;
        $this->currentKey = $currentKey;
    }

    public function getId(): Uuid
    {
        return $this->id;
    }

    public function getUser(): AbstractUser
    {
        return $this->user;
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function getPublicKey(): string
    {
        return $this->publicKey;
    }

    public function getCode(): string
    {
        return $this->code;
    }

    /**
     * @return array{salt: string, iterations: int, iv: string, data: string}
     */
    public function getPrivateKey(): array
    {
        return $this->privateKey;
    }

    /**
     * @param array{salt: string, iterations: int, iv: string, data: string} $privateKey
     */
    public function setPrivateKey(array $privateKey): void
    {
        $this->privateKey = $privateKey;
    }

    /**
     * @return array{salt: string, iterations: int, iv: string, data: string}
     */
    public function getRecoveryKey(): array
    {
        return $this->recoveryKey;
    }

    /**
     * @param array{salt: string, iterations: int, iv: string, data: string} $recoveryKey
     */
    public function setRecoveryKey(array $recoveryKey): void
    {
        $this->recoveryKey = $recoveryKey;
    }

    public function getCurrentKey(): Uuid
    {
        return $this->currentKey;
    }

    public function setCurrentKey(Uuid $currentKey): void
    {
        $this->currentKey = $currentKey;
    }
}

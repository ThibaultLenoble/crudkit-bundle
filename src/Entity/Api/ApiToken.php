<?php

declare(strict_types=1);

namespace CrudKit\Bundle\Entity\Api;

use CrudKit\Bundle\Audit\Attribute\Sensitive;
use CrudKit\Bundle\Entity\User\AbstractUser;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Types\UuidType;
use Symfony\Component\Uid\Uuid;

/**
 * Personal API access token. Only its SHA-256 is stored: the token is shown once, at creation.
 * The user association targets AbstractUser, resolved to the application user class.
 */
#[ORM\Entity]
#[ORM\Table(name: 'core_api_token')]
class ApiToken
{
    #[ORM\Id]
    #[ORM\Column(type: UuidType::NAME)]
    private Uuid $id;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE)]
    private \DateTimeImmutable $createdAt;

    public function __construct(
        #[ORM\ManyToOne(targetEntity: AbstractUser::class)]
        #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
        private AbstractUser $user,
        #[ORM\Column(length: 100)]
        private string $name,
        #[ORM\Column(length: 64, unique: true)]
        #[Sensitive]
        private string $tokenHash,
        #[ORM\Column(type: Types::DATETIME_IMMUTABLE, nullable: true)]
        private ?\DateTimeImmutable $expiresAt = null,
        /** Given by a login through the API, not created as a personal token */
        #[ORM\Column(options: ['default' => false])]
        private bool $login = false,
        /** Who uses the account of the user with this token, during an impersonation */
        #[ORM\ManyToOne(targetEntity: AbstractUser::class)]
        #[ORM\JoinColumn(onDelete: 'CASCADE')]
        private ?AbstractUser $impersonator = null,
    ) {
        $this->id = Uuid::v7();
        $this->createdAt = new \DateTimeImmutable();
    }

    public function getId(): Uuid
    {
        return $this->id;
    }

    public function getUser(): AbstractUser
    {
        return $this->user;
    }

    public function getName(): string
    {
        return $this->name;
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function getExpiresAt(): ?\DateTimeImmutable
    {
        return $this->expiresAt;
    }

    public function getImpersonator(): ?AbstractUser
    {
        return $this->impersonator;
    }

    public function isLogin(): bool
    {
        return $this->login;
    }

    public function isValid(\DateTimeImmutable $now): bool
    {
        return (!$this->expiresAt instanceof \DateTimeImmutable || $now < $this->expiresAt) && $this->user->isEnabled();
    }
}

<?php

declare(strict_types=1);

namespace App\Entity;

use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Types\UuidType;
use Symfony\Component\Uid\Uuid;
use Symfony\Component\Validator\Constraints as Assert;
use Tlenoble\CoreBundle\Resource\Attribute\Filter;
use Tlenoble\CoreBundle\Resource\Attribute\Searchable;
use Tlenoble\CoreBundle\Resource\Attribute\Sortable;
use Tlenoble\CoreBundle\Resource\SearchMode;

#[ORM\Entity]
#[ORM\Index(fields: ['lastName'])]
#[ORM\Index(fields: ['email'])]
#[ORM\Index(fields: ['firstName'])]
#[ORM\Index(fields: ['newsletter'])]
#[ORM\Index(fields: ['birthDate'])]
class Customer
{
    #[ORM\Id]
    #[ORM\Column(type: UuidType::NAME)]
    private Uuid $id;

    #[ORM\Column(length: 100)]
    #[Assert\NotBlank]
    #[Assert\Length(max: 100)]
    #[Searchable]
    private string $firstName = '';

    #[ORM\Column(length: 100)]
    #[Assert\NotBlank]
    #[Assert\Length(max: 100)]
    #[Sortable(default: 'asc')]
    #[Searchable]
    private string $lastName = '';

    #[ORM\Column(length: 180)]
    #[Assert\NotBlank]
    #[Assert\Email(mode: 'strict')]
    #[Assert\Length(max: 180)]
    #[Sortable]
    #[Searchable(mode: SearchMode::StartsWith)]
    private string $email = '';

    #[ORM\Column(type: Types::DATE_IMMUTABLE, nullable: true)]
    #[Filter]
    private ?\DateTimeImmutable $birthDate = null;

    #[ORM\Column]
    #[Filter]
    private bool $newsletter = false;

    public function __construct()
    {
        $this->id = Uuid::v7();
    }

    public function getId(): Uuid
    {
        return $this->id;
    }

    public function getFirstName(): string
    {
        return $this->firstName;
    }

    public function setFirstName(string $firstName): static
    {
        $this->firstName = $firstName;

        return $this;
    }

    public function getLastName(): string
    {
        return $this->lastName;
    }

    public function setLastName(string $lastName): static
    {
        $this->lastName = $lastName;

        return $this;
    }

    public function getEmail(): string
    {
        return $this->email;
    }

    public function setEmail(string $email): static
    {
        $this->email = $email;

        return $this;
    }

    public function getBirthDate(): ?\DateTimeImmutable
    {
        return $this->birthDate;
    }

    public function setBirthDate(?\DateTimeImmutable $birthDate): static
    {
        $this->birthDate = $birthDate;

        return $this;
    }

    public function isNewsletter(): bool
    {
        return $this->newsletter;
    }

    public function setNewsletter(bool $newsletter): static
    {
        $this->newsletter = $newsletter;

        return $this;
    }
}

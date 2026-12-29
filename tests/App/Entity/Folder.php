<?php

declare(strict_types=1);

namespace CrudKit\Bundle\Tests\App\Entity;

use CrudKit\Bundle\Resource\Attribute\Owner;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Types\UuidType;
use Symfony\Component\Uid\Uuid;

/**
 * Seen by its owner only.
 */
#[ORM\Entity]
class Folder implements \Stringable
{
    #[ORM\Id]
    #[ORM\Column(type: UuidType::NAME)]
    private Uuid $id;

    #[Owner]
    #[ORM\ManyToOne]
    private ?User $owner = null;

    #[ORM\Column(length: 100)]
    private string $title = '';

    public function __construct()
    {
        $this->id = Uuid::v7();
    }

    public function __toString(): string
    {
        return $this->title;
    }

    public function getId(): Uuid
    {
        return $this->id;
    }

    public function getOwner(): ?User
    {
        return $this->owner;
    }

    public function setOwner(User $owner): self
    {
        $this->owner = $owner;

        return $this;
    }

    public function getTitle(): string
    {
        return $this->title;
    }

    public function setTitle(string $title): self
    {
        $this->title = $title;

        return $this;
    }
}

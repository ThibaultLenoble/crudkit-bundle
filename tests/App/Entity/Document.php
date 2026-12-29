<?php

declare(strict_types=1);

namespace CrudKit\Bundle\Tests\App\Entity;

use CrudKit\Bundle\Resource\Attribute\Filter;
use CrudKit\Bundle\Resource\Attribute\Owner;
use CrudKit\Bundle\Resource\Attribute\Searchable;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Types\UuidType;
use Symfony\Component\Uid\Uuid;

/**
 * Seen by its owner only.
 */
#[ORM\Entity]
class Document implements \Stringable
{
    #[ORM\Id]
    #[ORM\Column(type: UuidType::NAME)]
    private Uuid $id;

    #[Owner]
    #[ORM\ManyToOne]
    private ?User $owner = null;

    #[ORM\Column(length: 100)]
    #[Searchable]
    private string $title = '';

    /** Found by typing (AutocompleteType) */
    #[ORM\ManyToOne]
    #[Filter(path: 'title')]
    private ?Folder $folder = null;

    /** Chosen in a list (EntityType) */
    #[ORM\ManyToOne]
    private ?Folder $copy = null;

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

    public function getFolder(): ?Folder
    {
        return $this->folder;
    }

    public function setFolder(?Folder $folder): self
    {
        $this->folder = $folder;

        return $this;
    }

    public function getCopy(): ?Folder
    {
        return $this->copy;
    }

    public function setCopy(?Folder $copy): self
    {
        $this->copy = $copy;

        return $this;
    }
}

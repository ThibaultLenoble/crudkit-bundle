<?php

declare(strict_types=1);

namespace CrudKit\Bundle\Tests\App\Entity;

use CrudKit\Bundle\Resource\Attribute\Filter;
use CrudKit\Bundle\Resource\Attribute\Searchable;
use CrudKit\Bundle\Resource\Attribute\Sortable;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Types\UuidType;
use Symfony\Component\Uid\Uuid;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\Validator\Context\ExecutionContextInterface;

#[ORM\Entity]
#[ORM\Index(fields: ['name'])]
#[ORM\Index(fields: ['price'])]
#[ORM\Index(fields: ['active'])]
#[ORM\Index(fields: ['releasedOn'])]
class Product
{
    #[ORM\Id]
    #[ORM\Column(type: UuidType::NAME)]
    private Uuid $id;

    #[ORM\Column(length: 120)]
    #[Sortable(default: 'asc')]
    #[Searchable]
    #[Assert\NotBlank]
    #[Assert\Length(max: 120)]
    private string $name = '';

    #[ORM\Column]
    #[Sortable]
    #[Filter]
    #[Assert\PositiveOrZero]
    private int $price = 0;

    #[ORM\Column]
    #[Filter]
    private bool $active = true;

    #[ORM\ManyToOne]
    #[Filter(path: 'name')]
    #[Sortable(path: 'name')]
    #[Searchable(path: 'name')]
    private ?Category $category = null;

    /**
     * Never in the form: checks that a submitted value cannot reach it (mass assignment).
     */
    #[ORM\Column]
    private bool $featured = false;

    /** A date range filter */
    #[ORM\Column(type: Types::DATE_IMMUTABLE, nullable: true)]
    #[Filter]
    private ?\DateTimeImmutable $releasedOn = null;

    /** @var Collection<int, Category> to-many association: its changes go to the activity log */
    #[ORM\ManyToMany(targetEntity: Category::class)]
    #[ORM\JoinTable(name: 'product_tag')]
    private Collection $tags;

    public function __construct()
    {
        $this->tags = new ArrayCollection();
        $this->id = Uuid::v7();
    }

    public function getId(): Uuid
    {
        return $this->id;
    }

    public function getReleasedOn(): ?\DateTimeImmutable
    {
        return $this->releasedOn;
    }

    public function setReleasedOn(?\DateTimeImmutable $releasedOn): self
    {
        $this->releasedOn = $releasedOn;

        return $this;
    }

    public function getName(): string
    {
        return $this->name;
    }

    public function setName(string $name): self
    {
        $this->name = $name;

        return $this;
    }

    public function getPrice(): int
    {
        return $this->price;
    }

    public function setPrice(int $price): self
    {
        $this->price = $price;

        return $this;
    }

    public function isActive(): bool
    {
        return $this->active;
    }

    public function setActive(bool $active): self
    {
        $this->active = $active;

        return $this;
    }

    public function getCategory(): ?Category
    {
        return $this->category;
    }

    public function setCategory(?Category $category): self
    {
        $this->category = $category;

        return $this;
    }

    public function isFeatured(): bool
    {
        return $this->featured;
    }

    public function setFeatured(bool $featured): self
    {
        $this->featured = $featured;

        return $this;
    }

    public function addTag(Category $tag): static
    {
        if (!$this->tags->contains($tag)) {
            $this->tags->add($tag);
        }

        return $this;
    }

    public function removeTag(Category $tag): static
    {
        $this->tags->removeElement($tag);

        return $this;
    }

    /**
     * Spans two fields: a bulk edit of one can break it on some items only.
     */
    #[Assert\Callback]
    public function validatePrice(ExecutionContextInterface $context): void
    {
        if ($this->active && $this->price <= 0) {
            $context->buildViolation('An active product needs a price.')->atPath('active')->addViolation();
        }
    }
}

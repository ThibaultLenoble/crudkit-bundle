<?php

declare(strict_types=1);

namespace CrudKit\Bundle\Tests\App\Entity;

use CrudKit\Bundle\Resource\Attribute\Filter;
use CrudKit\Bundle\Resource\Attribute\Searchable;
use CrudKit\Bundle\Resource\Attribute\Sortable;
use CrudKit\Bundle\Resource\SearchMode;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Types\UuidType;
use Symfony\Component\Uid\Uuid;

#[ORM\Entity]
#[ORM\Index(fields: ['name'])]
class Category implements \Stringable
{
    #[ORM\Id]
    #[ORM\Column(type: UuidType::NAME)]
    private Uuid $id;

    public function __construct(
        #[ORM\Column(length: 100)]
        #[Sortable(default: 'asc')]
        #[Searchable(mode: SearchMode::StartsWith)]
        // A text filter
        #[Filter]
        private string $name = '',
    ) {
        $this->id = Uuid::v7();
    }

    public function getId(): Uuid
    {
        return $this->id;
    }

    public function getName(): string
    {
        return $this->name;
    }

    public function __toString(): string
    {
        return $this->name;
    }
}

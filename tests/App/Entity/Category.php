<?php

declare(strict_types=1);

namespace Tlenoble\CoreBundle\Tests\App\Entity;

use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Types\UuidType;
use Symfony\Component\Uid\Uuid;
use Tlenoble\CoreBundle\Resource\Attribute\Searchable;
use Tlenoble\CoreBundle\Resource\Attribute\Sortable;
use Tlenoble\CoreBundle\Resource\SearchMode;

#[ORM\Entity]
class Category implements \Stringable
{
    #[ORM\Id]
    #[ORM\Column(type: UuidType::NAME)]
    private Uuid $id;

    public function __construct(
        #[ORM\Column(length: 100)]
        #[Sortable(default: 'asc')]
        #[Searchable(mode: SearchMode::StartsWith)]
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

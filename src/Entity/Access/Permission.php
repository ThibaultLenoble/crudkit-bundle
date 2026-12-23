<?php

declare(strict_types=1);

namespace Tlenoble\CoreBundle\Entity\Access;

use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Types\UuidType;
use Symfony\Component\Uid\Uuid;

/**
 * Roles granted one permission ("product.edit", "core.security.manage"), set from the
 * back-office. It replaces the role declared in the code; no row means the code decides.
 */
#[ORM\Entity]
#[ORM\Table(name: 'core_permission')]
class Permission
{
    #[ORM\Id]
    #[ORM\Column(type: UuidType::NAME)]
    private Uuid $id;

    /**
     * @param list<string> $roles
     */
    public function __construct(
        #[ORM\Column(length: 120, unique: true)]
        private string $attribute,
        #[ORM\Column(type: Types::JSON)]
        private array $roles = [],
    ) {
        $this->id = Uuid::v7();
    }

    public function getAttribute(): string
    {
        return $this->attribute;
    }

    /**
     * @return list<string>
     */
    public function getRoles(): array
    {
        return $this->roles;
    }

    /**
     * @param list<string> $roles
     */
    public function setRoles(array $roles): static
    {
        $roles = array_values(array_unique($roles));
        sort($roles);
        $this->roles = $roles;

        return $this;
    }
}

<?php

declare(strict_types=1);

namespace Tlenoble\CoreBundle\Entity\Access;

use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Types\UuidType;
use Symfony\Bridge\Doctrine\Validator\Constraints\UniqueEntity;
use Symfony\Component\Uid\Uuid;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * A role managed from the back-office. Users keep role codes; a role includes the roles it
 * inherits from, by code, so it can include a role of the configuration (ROLE_ADMIN) too.
 * ROLE_SUPER_ADMIN is built in and never stored.
 */
#[ORM\Entity]
#[ORM\Table(name: 'core_role')]
#[UniqueEntity(fields: ['code'], message: 'core.security.role.code_taken')]
class Role
{
    public const string PATTERN = '/^ROLE_[A-Z0-9_]{1,50}$/';

    /** Built in or set by Symfony: never created from the back-office */
    public const array RESERVED = ['ROLE_SUPER_ADMIN', 'ROLE_USER', 'ROLE_PREVIOUS_ADMIN', 'ROLE_ALLOWED_TO_SWITCH'];

    #[ORM\Id]
    #[ORM\Column(type: UuidType::NAME)]
    private Uuid $id;

    #[ORM\Column(length: 60, unique: true)]
    #[Assert\NotBlank]
    #[Assert\Regex(pattern: self::PATTERN, message: 'core.security.role.code_invalid')]
    #[Assert\NotIdenticalTo(value: 'ROLE_SUPER_ADMIN', message: 'core.security.role.code_reserved')]
    #[Assert\Choice(choices: self::RESERVED, message: 'core.security.role.code_reserved', match: false)]
    private string $code = '';

    #[ORM\Column(length: 100)]
    #[Assert\NotBlank]
    #[Assert\Length(max: 100)]
    private string $label = '';

    /** @var list<string> codes of the included roles */
    #[ORM\Column(type: Types::JSON)]
    #[Assert\All([new Assert\Regex(pattern: self::PATTERN)])]
    private array $parents = [];

    public function __construct()
    {
        $this->id = Uuid::v7();
    }

    public function getId(): Uuid
    {
        return $this->id;
    }

    public function getCode(): string
    {
        return $this->code;
    }

    public function setCode(string $code): static
    {
        $this->code = strtoupper(trim($code));

        return $this;
    }

    public function getLabel(): string
    {
        return $this->label;
    }

    public function setLabel(string $label): static
    {
        $this->label = trim($label);

        return $this;
    }

    /**
     * @return list<string>
     */
    public function getParents(): array
    {
        return $this->parents;
    }

    /**
     * @param list<string> $parents
     */
    public function setParents(array $parents): static
    {
        $parents = array_values(array_unique(array_diff($parents, [$this->code])));
        sort($parents);
        $this->parents = $parents;

        return $this;
    }
}

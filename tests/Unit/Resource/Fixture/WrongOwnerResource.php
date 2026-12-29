<?php

declare(strict_types=1);

namespace CrudKit\Bundle\Tests\Unit\Resource\Fixture;

use CrudKit\Bundle\Resource\Action;
use CrudKit\Bundle\Resource\Attribute\Owner;
use CrudKit\Bundle\Resource\ResourceDefinition;
use CrudKit\Bundle\Resource\ResourceInterface;
use CrudKit\Bundle\Tests\App\Entity\Category;
use Doctrine\ORM\Mapping as ORM;

/**
 * Its owner is not a user. Both the resource and its entity.
 */
final class WrongOwnerResource implements ResourceInterface
{
    #[Owner]
    #[ORM\ManyToOne]
    public ?Category $owner = null;

    public static function definition(): ResourceDefinition
    {
        return ResourceDefinition::create('wrong', self::class)->actions(Action::Index)->listField('owner');
    }
}

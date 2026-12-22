<?php

declare(strict_types=1);

namespace Tlenoble\CoreBundle\Tests\Unit\Resource\Fixture;

use Tlenoble\CoreBundle\Resource\Action;
use Tlenoble\CoreBundle\Resource\ResourceDefinition;
use Tlenoble\CoreBundle\Resource\ResourceInterface;
use Tlenoble\CoreBundle\Tests\App\Entity\Category;

/**
 * Creates items, then sends to an edit form it does not have.
 */
final class RedirectToMissingPageResource implements ResourceInterface
{
    public static function definition(): ResourceDefinition
    {
        return ResourceDefinition::create('misdirected', Category::class)
            ->actions(Action::Index, Action::New)
            ->listField('name')
            ->redirectAfter(new: Action::Edit);
    }
}

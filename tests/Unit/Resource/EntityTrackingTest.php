<?php

declare(strict_types=1);

namespace CrudKit\Bundle\Tests\Unit\Resource;

use CrudKit\Bundle\DependencyInjection\Resource\ListAttributeReader;
use CrudKit\Bundle\Entity\User\AbstractUser;
use CrudKit\Bundle\Tests\App\Entity\User;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Config\Resource\FileResource;
use Symfony\Component\DependencyInjection\ContainerBuilder;

/**
 * The attributes of an entity sit on private properties, which the reflection resource of the
 * container does not sign: its files are tracked, so that a change rebuilds the container.
 */
final class EntityTrackingTest extends TestCase
{
    public function testTheFilesOfTheEntityAndOfItsParentsAreTracked(): void
    {
        $container = new ContainerBuilder();

        ListAttributeReader::track($container, new \ReflectionClass(User::class));

        $files = array_map(
            static fn (FileResource $resource): string => $resource->getResource(),
            array_values(array_filter($container->getResources(), static fn (object $resource): bool => $resource instanceof FileResource)),
        );
        self::assertContains((string) new \ReflectionClass(User::class)->getFileName(), $files);
        self::assertContains((string) new \ReflectionClass(AbstractUser::class)->getFileName(), $files);
    }
}

<?php

declare(strict_types=1);

namespace CrudKit\Bundle\Tests\Unit\Resource;

use CrudKit\Bundle\DependencyInjection\Resource\EncryptedProperty;
use CrudKit\Bundle\DependencyInjection\Resource\ResourcePass;
use CrudKit\Bundle\Resource\ResourceRegistry;
use CrudKit\Bundle\Tests\App\Entity\User;
use CrudKit\Bundle\Tests\Unit\Resource\Fixture\EncryptedResource;
use CrudKit\Bundle\Tests\Unit\Resource\Fixture\WrongOwnerResource;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Exception\InvalidArgumentException;

/**
 * An encrypted column can be shown, never compared: said at build time, not by an empty list.
 */
final class EncryptedFieldTest extends TestCase
{
    #[TestWith(['search'])]
    #[TestWith(['sort'])]
    public function testComparingAnEncryptedColumnFailsTheBuild(string $case): void
    {
        EncryptedResource::$case = $case;
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('"firstName" is encrypted');

        $this->compile();
    }

    public function testSealedValueOfOthersCannotBeEditedInBulk(): void
    {
        EncryptedResource::$case = 'bulk';
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('"content" is sealed');

        $this->compile();
    }

    public function testOwnerThatIsNotAUserFailsTheBuild(): void
    {
        $container = new ContainerBuilder();
        $container->register(ResourceRegistry::class);
        $container->register(WrongOwnerResource::class)->addTag(ResourcePass::TAG);
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('#[Owner] is for an association to one user');

        new ResourcePass()->process($container);
    }

    public function testShowingItIsAllowed(): void
    {
        EncryptedResource::$case = 'show';

        self::assertArrayHasKey('people', $this->compile());
    }

    public function testAddressIsEncryptedWithTheOptionOnly(): void
    {
        $container = new ContainerBuilder();
        $container->setParameter('crud_kit.encryption.enabled', false);
        self::assertFalse(EncryptedProperty::isPath('email', new \ReflectionClass(User::class), $container));

        $container->setParameter('crud_kit.encryption.enabled', true);
        self::assertTrue(EncryptedProperty::isPath('email', new \ReflectionClass(User::class), $container));
        self::assertFalse(EncryptedProperty::isPath('enabled', new \ReflectionClass(User::class), $container));
    }

    /**
     * @return array<mixed>
     */
    private function compile(): array
    {
        $container = new ContainerBuilder();
        $container->register(ResourceRegistry::class);
        $container->register(EncryptedResource::class)->addTag(ResourcePass::TAG);
        new ResourcePass()->process($container);
        $definitions = $container->getDefinition(ResourceRegistry::class)->getArgument('$definitions');
        self::assertIsArray($definitions);

        return $definitions;
    }
}

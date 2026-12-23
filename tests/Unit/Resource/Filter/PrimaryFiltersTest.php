<?php

declare(strict_types=1);

namespace CrudKit\Bundle\Tests\Unit\Resource\Filter;

use CrudKit\Bundle\DependencyInjection\Resource\ResourcePass;
use CrudKit\Bundle\Resource\Filter\FilterField;
use CrudKit\Bundle\Resource\Filter\FilterTypeInterface;
use CrudKit\Bundle\Resource\Filter\Type\BooleanFilter;
use CrudKit\Bundle\Resource\ResourceDefinition;
use CrudKit\Bundle\Resource\ResourceRegistry;
use CrudKit\Bundle\Tests\App\Entity\Product;
use CrudKit\Bundle\Tests\Unit\Resource\Filter\Fixture\UnknownPrimaryFilterResource;
use PHPUnit\Framework\TestCase;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Exception\InvalidArgumentException;

/**
 * The filters shown in the row of a list: the first four declared, or those of primaryFilters().
 */
final class PrimaryFiltersTest extends TestCase
{
    public function testFirstFourDeclaredByDefault(): void
    {
        self::assertSame(['a', 'b', 'c', 'd'], self::paths($this->definition()->getPrimaryFilters()));
    }

    public function testPrimaryFiltersChooseThemAndTheirOrder(): void
    {
        $definition = $this->definition()->primaryFilters('e', 'b', 'e');

        self::assertSame(['e', 'b'], self::paths($definition->getPrimaryFilters()));
        // Compiled into the container and read back
        self::assertSame(['e', 'b'], self::paths(ResourceDefinition::fromArray($definition->toArray())->getPrimaryFilters()));
    }

    public function testUnknownPrimaryFilterFailsTheBuild(): void
    {
        $container = new ContainerBuilder();
        $container->register(ResourceRegistry::class, ResourceRegistry::class);
        $container->register(UnknownPrimaryFilterResource::class, UnknownPrimaryFilterResource::class)->addTag(ResourcePass::TAG);
        foreach (['boolean', 'number_range', 'entity', 'date_range'] as $type) {
            $container->register($type, BooleanFilter::class)->addTag(FilterTypeInterface::TAG, ['name' => $type]);
        }

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('primaryFilters(): "colour" is not a filter of the resource');

        new ResourcePass()->process($container);
    }

    private function definition(): ResourceDefinition
    {
        $definition = ResourceDefinition::create('thing', Product::class);
        foreach (['a', 'b', 'c', 'd', 'e'] as $path) {
            $definition = $definition->filter($path, 'text');
        }

        return $definition;
    }

    /**
     * @param list<FilterField> $filters
     *
     * @return list<string>
     */
    private static function paths(array $filters): array
    {
        return array_map(static fn (FilterField $filter): string => $filter->path, $filters);
    }
}

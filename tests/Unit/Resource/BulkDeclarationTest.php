<?php

declare(strict_types=1);

namespace CrudKit\Bundle\Tests\Unit\Resource;

use CrudKit\Bundle\DependencyInjection\Resource\ResourcePass;
use CrudKit\Bundle\Resource\Bulk\BulkActionInterface;
use CrudKit\Bundle\Resource\Filter\FilterTypeInterface;
use CrudKit\Bundle\Resource\Filter\Type\BooleanFilter;
use CrudKit\Bundle\Resource\ResourceDefinition;
use CrudKit\Bundle\Resource\ResourceRegistry;
use CrudKit\Bundle\Tests\App\Bulk\FeatureProducts;
use CrudKit\Bundle\Tests\Unit\Resource\Fixture\BulkEditResource;
use PHPUnit\Framework\TestCase;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Exception\InvalidArgumentException;

final class BulkDeclarationTest extends TestCase
{
    public function testBulkEditOfAMissingPropertyFailsTheBuild(): void
    {
        BulkEditResource::$case = 'missing';
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('has no property "colour"');

        $this->compile(BulkEditResource::class);
    }

    public function testBulkEditNeedsTheEditAction(): void
    {
        BulkEditResource::$case = 'no_edit';
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('bulkEdit() needs the edit action');

        $this->compile(BulkEditResource::class);
    }

    public function testBulkEditTakesPropertiesNotPaths(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        ResourceDefinition::create('thing', \stdClass::class)->bulkEdit('category.name');
    }

    public function testBulkActionOfAnUnknownResourceFailsTheBuild(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('no resource is named "ghost"');

        BulkEditResource::$case = 'plain';
        $this->compile(BulkEditResource::class, ['resource' => 'ghost', 'name' => 'feature']);
    }

    public function testBulkActionCannotTakeACoreName(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('invalid name "delete"');

        BulkEditResource::$case = 'plain';
        $this->compile(BulkEditResource::class, ['resource' => 'bulky', 'name' => 'delete']);
    }

    public function testBulkActionNeedsTheActionItRequires(): void
    {
        $this->expectException(InvalidArgumentException::class);
        // List and detail only: no edit action
        $this->expectExceptionMessage('bulk action "feature" requires the "edit" action');

        BulkEditResource::$case = 'plain';
        $this->compile(BulkEditResource::class, ['resource' => 'bulky', 'name' => 'feature']);
    }

    /**
     * @param class-string                               $resource
     * @param array{resource: string, name: string}|null $bulk
     */
    private function compile(string $resource, ?array $bulk = null): ContainerBuilder
    {
        $container = new ContainerBuilder();
        $container->register(ResourceRegistry::class, ResourceRegistry::class);
        $container->register($resource, $resource)->addTag(ResourcePass::TAG);
        // The filter types of the entity attributes (any class: only their names are checked)
        foreach (['text', 'boolean', 'number_range', 'entity', 'date_range'] as $type) {
            $container->register($type, BooleanFilter::class)->addTag(FilterTypeInterface::TAG, ['name' => $type]);
        }
        if (null !== $bulk) {
            $tag = [...$bulk, 'key' => $bulk['resource'] . '.' . $bulk['name'], 'label' => 'Feature', 'requires' => 'edit', 'translationDomain' => 'resources'];
            $container->register(FeatureProducts::class, FeatureProducts::class)->addTag(BulkActionInterface::TAG, $tag);
        }
        new ResourcePass()->process($container);

        return $container;
    }
}

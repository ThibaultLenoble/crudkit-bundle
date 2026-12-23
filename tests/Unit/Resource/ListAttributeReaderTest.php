<?php

declare(strict_types=1);

namespace CrudKit\Bundle\Tests\Unit\Resource;

use CrudKit\Bundle\DependencyInjection\Resource\ListAttributeReader;
use CrudKit\Bundle\Resource\Attribute\Searchable;
use CrudKit\Bundle\Resource\Attribute\Sortable;
use CrudKit\Bundle\Resource\ResourceDefinition;
use CrudKit\Bundle\Resource\SearchMode;
use CrudKit\Bundle\Tests\App\Entity\Category;
use CrudKit\Bundle\Tests\App\Entity\Product;
use Doctrine\ORM\Mapping as ORM;
use PHPUnit\Framework\TestCase;
use Symfony\Component\DependencyInjection\Exception\InvalidArgumentException;

final class ListAttributeReaderTest extends TestCase
{
    public function testAttributesJoinTheDefinition(): void
    {
        $definition = $this->apply(new class {
            #[Sortable(default: 'desc')]
            #[Searchable(mode: SearchMode::Exact)]
            public string $reference = '';

            #[Sortable]
            public int $stock = 0;

            #[ORM\ManyToOne]
            #[Sortable(path: 'name')]
            #[Searchable(path: 'name', mode: SearchMode::StartsWith)]
            public ?Category $category = null;
        });

        self::assertSame(['reference', 'stock', 'category.name'], $definition->getSortablePaths());
        self::assertSame('reference', $definition->getSortField());
        self::assertSame('desc', $definition->getSortDirection());
        self::assertSame(['reference', 'category.name'], $definition->getSearchFields());
        self::assertSame(SearchMode::Exact, $definition->getSearchMode('reference'));
        self::assertSame(SearchMode::StartsWith, $definition->getSearchMode('category.name'));
    }

    public function testSortOfTheDefinitionWinsOverTheDefaultOfAnAttribute(): void
    {
        $definition = $this->apply(new class {
            #[Sortable(default: 'asc')]
            public string $name = '';
        }, ResourceDefinition::create('thing', Product::class)->listField('price')->sortBy('price', 'desc'));

        self::assertSame('price', $definition->getSortField());
    }

    public function testAssociationNeedsTheFieldOfItsTarget(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('name the field of the target');

        $this->apply(new class {
            #[ORM\ManyToOne]
            #[Sortable]
            public ?Category $category = null;
        });
    }

    public function testUnknownFieldOfTheTargetIsRefused(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('has no property "title"');

        $this->apply(new class {
            #[ORM\ManyToOne]
            #[Searchable(path: 'title')]
            public ?Category $category = null;
        });
    }

    public function testPathIsOnlyForAnAssociation(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('only for an association');

        $this->apply(new class {
            #[Sortable(path: 'name')]
            public string $name = '';
        });
    }

    public function testSearchNeedsATextProperty(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('needs a text property');

        $this->apply(new class {
            #[Searchable]
            public int $stock = 0;
        });
    }

    private function apply(object $entity, ?ResourceDefinition $definition = null): ResourceDefinition
    {
        return ListAttributeReader::apply($definition ?? ResourceDefinition::create('thing', Product::class)->listField('name'), new \ReflectionClass($entity));
    }
}

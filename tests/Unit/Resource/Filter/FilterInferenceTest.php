<?php

declare(strict_types=1);

namespace CrudKit\Bundle\Tests\Unit\Resource\Filter;

use CrudKit\Bundle\DependencyInjection\Resource\ListAttributeReader;
use CrudKit\Bundle\Resource\Attribute\Filter;
use CrudKit\Bundle\Resource\Filter\FilterField;
use CrudKit\Bundle\Resource\ResourceDefinition;
use CrudKit\Bundle\Resource\SearchMode;
use CrudKit\Bundle\Tests\App\Entity\Category;
use CrudKit\Bundle\Tests\App\Entity\Product;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use PHPUnit\Framework\TestCase;
use Symfony\Component\DependencyInjection\Exception\InvalidArgumentException;

final class FilterInferenceTest extends TestCase
{
    public function testTypeFollowsTheProperty(): void
    {
        $definition = $this->apply(new class {
            #[Filter]
            public bool $active = false;

            #[Filter]
            public int $stock = 0;

            #[ORM\Column(type: Types::DECIMAL)]
            #[Filter]
            public ?string $price = null;

            #[ORM\Column(type: Types::DATE_IMMUTABLE)]
            #[Filter]
            public ?\DateTimeImmutable $birthDate = null;

            #[Filter(label: 'Created')]
            public ?\DateTimeImmutable $createdAt = null;

            #[Filter]
            public ?SearchMode $mode = null;

            #[Filter]
            public string $reference = '';

            #[ORM\ManyToOne]
            #[Filter(path: 'name')]
            public ?Category $category = null;

            #[Filter(type: 'postcode')]
            public string $postcode = '';
        });

        $filters = [];
        foreach ($definition->getFilters() as $filter) {
            $filters[$filter->path] = $filter;
        }

        self::assertSame(
            [
                'active' => 'boolean', 'stock' => 'number_range', 'price' => 'number_range', 'birthDate' => 'date_range', 'createdAt' => 'date_range',
                'mode' => 'choice', 'reference' => 'text', 'category' => 'entity', 'postcode' => 'postcode',
            ],
            array_map(static fn (FilterField $filter): string => $filter->type, $filters),
        );
        self::assertSame(['datetime' => false], self::find($definition, 'birthDate')->options);
        self::assertSame(['datetime' => true], self::find($definition, 'createdAt')->options);
        self::assertSame('Created', self::find($definition, 'createdAt')->label);
        self::assertSame(SearchMode::class, self::find($definition, 'mode')->option('enum'));
        self::assertSame(['class' => Category::class, 'label' => 'name'], self::find($definition, 'category')->options);
    }

    public function testFiltersSurviveTheCompiledArray(): void
    {
        $definition = ResourceDefinition::create('thing', Product::class)->listField('name')->filter('price', 'number_range', 'Price', ['x' => 1]);

        self::assertEquals($definition->getFilters(), ResourceDefinition::fromArray($definition->toArray())->getFilters());
    }

    public function testMultipleIsKeptForChoicesAndAssociations(): void
    {
        $definition = $this->apply(new class {
            #[Filter(multiple: true)]
            public ?SearchMode $mode = null;

            #[ORM\ManyToOne]
            #[Filter(path: 'name', multiple: true)]
            public ?Category $category = null;

            #[Filter]
            public ?SearchMode $single = null;
        });

        self::assertSame(['enum' => SearchMode::class, 'multiple' => true], self::find($definition, 'mode')->options);
        self::assertSame(['class' => Category::class, 'label' => 'name', 'multiple' => true], self::find($definition, 'category')->options);
        self::assertSame(['enum' => SearchMode::class], self::find($definition, 'single')->options);
    }

    public function testMultipleIsRefusedOnASingleValueFilter(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('not a "boolean" filter');

        $this->apply(new class {
            #[Filter(multiple: true)]
            public bool $active = true;
        });
    }

    public function testPropertyWithoutAFittingTypeIsRefused(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('no filter type fits');

        $this->apply(new class {
            /** @var list<string> */
            #[Filter]
            public array $tags = [];
        });
    }

    public function testPathIsOnlyForAnAssociation(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('only for an association');

        $this->apply(new class {
            #[Filter(path: 'name')]
            public string $reference = '';
        });
    }

    public function testPathMustExistOnTheTarget(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('has no property "missing"');

        $this->apply(new class {
            #[ORM\ManyToOne]
            #[Filter(path: 'missing')]
            public ?Category $category = null;
        });
    }

    public function testInvalidTypeNameIsRefused(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        new FilterField('price', 'Bad Type');
    }

    private static function find(ResourceDefinition $definition, string $path): FilterField
    {
        foreach ($definition->getFilters() as $filter) {
            if ($filter->path === $path) {
                return $filter;
            }
        }

        self::fail(\sprintf('No filter on "%s".', $path));
    }

    private function apply(object $entity): ResourceDefinition
    {
        return ListAttributeReader::apply(ResourceDefinition::create('thing', Product::class)->listField('name'), new \ReflectionClass($entity));
    }
}

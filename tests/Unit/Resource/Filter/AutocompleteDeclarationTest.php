<?php

declare(strict_types=1);

namespace Tlenoble\CoreBundle\Tests\Unit\Resource\Filter;

use Doctrine\ORM\Mapping as ORM;
use PHPUnit\Framework\TestCase;
use Symfony\Component\DependencyInjection\Exception\InvalidArgumentException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;
use Tlenoble\CoreBundle\DependencyInjection\Resource\ListAttributeReader;
use Tlenoble\CoreBundle\Resource\Attribute\Autocomplete;
use Tlenoble\CoreBundle\Resource\Attribute\Filter;
use Tlenoble\CoreBundle\Resource\AutocompleteSources;
use Tlenoble\CoreBundle\Resource\ResourceDefinition;
use Tlenoble\CoreBundle\Resource\ResourceRegistry;
use Tlenoble\CoreBundle\Tests\App\Entity\Category;
use Tlenoble\CoreBundle\Tests\App\Entity\Product;

final class AutocompleteDeclarationTest extends TestCase
{
    public function testFilterOnAnAssociationMakesItSearchable(): void
    {
        $definition = $this->apply(new class {
            #[ORM\ManyToOne]
            #[Filter(path: 'name')]
            public ?Category $category = null;
        });

        self::assertSame(['class' => Category::class, 'label' => 'name'], $definition->getAutocomplete('category'));
    }

    public function testFilterCanTurnTheSearchOff(): void
    {
        $definition = $this->apply(new class {
            #[ORM\ManyToOne]
            #[Filter(path: 'name', autocomplete: false)]
            public ?Category $category = null;
        });

        self::assertNull($definition->getAutocomplete('category'));
        self::assertCount(1, $definition->getFilters());
    }

    public function testAttributeMakesAnAssociationSearchableForTheForms(): void
    {
        $definition = $this->apply(new class {
            #[ORM\ManyToOne]
            #[Autocomplete(label: 'name')]
            public ?Category $category = null;
        });

        self::assertSame(['class' => Category::class, 'label' => 'name'], $definition->getAutocomplete('category'));
        self::assertSame([], $definition->getFilters());
        self::assertEquals($definition->getAutocompletes(), ResourceDefinition::fromArray($definition->toArray())->getAutocompletes());
    }

    public function testLabelMustBeATextOfTheTarget(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('must be a string property of');

        $this->apply(new class {
            #[ORM\ManyToOne]
            #[Autocomplete(label: 'id')]
            public ?Category $category = null;
        });
    }

    public function testOnlyAnAssociationIsSearchable(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('only for an association');

        $this->apply(new class {
            #[Autocomplete(label: 'name')]
            public string $name = '';
        });
    }

    public function testCallerWhoMayNotUseTheResourceIsDenied(): void
    {
        $sources = new AutocompleteSources($this->registry(), $this->checker(false));

        $this->expectException(AccessDeniedException::class);

        $sources->get('product', 'category');
    }

    public function testUnknownSourceIsNotFound(): void
    {
        $sources = new AutocompleteSources($this->registry(), $this->checker(true));

        self::assertSame(Category::class, $sources->get('product', 'category')['class']);

        $this->expectException(NotFoundHttpException::class);
        $sources->get('product', 'name');
    }

    private function registry(): ResourceRegistry
    {
        $definition = ResourceDefinition::create('product', Product::class)->listField('name')->autocomplete('category', Category::class, 'name');

        return new ResourceRegistry(['product' => $definition->toArray()]);
    }

    private function checker(bool $granted): AuthorizationCheckerInterface
    {
        $checker = self::createStub(AuthorizationCheckerInterface::class);
        $checker->method('isGranted')->willReturn($granted);

        return $checker;
    }

    private function apply(object $entity): ResourceDefinition
    {
        return ListAttributeReader::apply(ResourceDefinition::create('thing', Product::class)->listField('name'), new \ReflectionClass($entity));
    }
}

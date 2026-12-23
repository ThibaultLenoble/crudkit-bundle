<?php

declare(strict_types=1);

namespace CrudKit\Bundle\Tests\Unit\Resource;

use CrudKit\Bundle\DependencyInjection\Resource\ResourcePass;
use CrudKit\Bundle\Resource\Action;
use CrudKit\Bundle\Resource\ResourceDefinition;
use CrudKit\Bundle\Resource\ResourceRegistry;
use CrudKit\Bundle\Tests\App\Entity\Product;
use CrudKit\Bundle\Tests\Unit\Resource\Fixture\RedirectToMissingPageResource;
use PHPUnit\Framework\TestCase;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Exception\InvalidArgumentException;

final class RedirectAfterTest extends TestCase
{
    public function testDetailIsTheDefault(): void
    {
        $definition = ResourceDefinition::create('thing', Product::class);

        self::assertSame(Action::Show, $definition->getRedirectAfter(Action::New));
        self::assertSame(Action::Show, $definition->getRedirectAfter(Action::Edit));
    }

    public function testEachFormHasItsOwnPage(): void
    {
        $definition = ResourceDefinition::create('thing', Product::class)->redirectAfter(new: Action::New, edit: Action::Index);
        $compiled = ResourceDefinition::fromArray($definition->toArray());

        self::assertSame(Action::New, $compiled->getRedirectAfter(Action::New));
        self::assertSame(Action::Index, $compiled->getRedirectAfter(Action::Edit));
    }

    public function testDeleteIsNotAPage(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        ResourceDefinition::create('thing', Product::class)->redirectAfter(edit: Action::Delete);
    }

    public function testDisabledPageFailsTheBuild(): void
    {
        $container = new ContainerBuilder();
        $container->register(ResourceRegistry::class, ResourceRegistry::class);
        $container->register(RedirectToMissingPageResource::class, RedirectToMissingPageResource::class)->addTag(ResourcePass::TAG);

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('after "new", the page "edit" is not an action of the resource');

        new ResourcePass()->process($container);
    }
}

<?php

declare(strict_types=1);

namespace Tlenoble\CoreBundle\Tests\Unit\Resource\Filter;

use PHPUnit\Framework\TestCase;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Exception\InvalidArgumentException;
use Tlenoble\CoreBundle\DependencyInjection\Resource\ResourcePass;
use Tlenoble\CoreBundle\Resource\Filter\FilterTypeInterface;
use Tlenoble\CoreBundle\Resource\Filter\Type\BooleanFilter;
use Tlenoble\CoreBundle\Resource\ResourceRegistry;
use Tlenoble\CoreBundle\Tests\Unit\Resource\Filter\Fixture\PostcodeResource;

/**
 * A filter whose type no service declares fails the build, not the first request.
 */
final class FilterTypeCheckTest extends TestCase
{
    public function testUnknownFilterTypeFailsTheBuild(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('filter "name" has the type "postcode", which no #[AsFilterType] declares');

        $this->compile(false);
    }

    public function testDeclaredFilterTypeIsAccepted(): void
    {
        $container = $this->compile(true);

        $definitions = $container->getDefinition(ResourceRegistry::class)->getArgument('$definitions');
        self::assertIsArray($definitions);
        self::assertArrayHasKey('unchecked_thing', $definitions);
    }

    private function compile(bool $declarePostcode): ContainerBuilder
    {
        $container = new ContainerBuilder();
        $container->register(ResourceRegistry::class, ResourceRegistry::class);
        $container->register(PostcodeResource::class, PostcodeResource::class)->addTag(ResourcePass::TAG);
        // The filters of the Product attributes, and the one of the definition
        foreach ([...['boolean', 'number_range', 'entity'], ...$declarePostcode ? ['postcode'] : []] as $type) {
            $container->register($type, BooleanFilter::class)->addTag(FilterTypeInterface::TAG, ['name' => $type]);
        }
        new ResourcePass()->process($container);

        return $container;
    }
}

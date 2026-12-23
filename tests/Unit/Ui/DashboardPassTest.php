<?php

declare(strict_types=1);

namespace CrudKit\Bundle\Tests\Unit\Ui;

use CrudKit\Bundle\DependencyInjection\Ui\DashboardPass;
use CrudKit\Bundle\Tests\App\Dashboard\AdminNote;
use CrudKit\Bundle\Ui\Dashboard\DashboardRenderer;
use PHPUnit\Framework\TestCase;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Definition;

final class DashboardPassTest extends TestCase
{
    public function testWidgetsAreSortedByOrder(): void
    {
        $container = $this->container();
        $this->widget($container, 'late', AdminNote::class, ['template' => 'late.html.twig', 'order' => 50]);
        $this->widget($container, 'early', AdminNote::class, ['template' => 'early.html.twig', 'order' => -5, 'wide' => true, 'permission' => 'ROLE_X']);

        new DashboardPass()->process($container);

        self::assertSame([
            ['service' => 'early', 'template' => 'early.html.twig', 'wide' => true, 'permission' => 'ROLE_X'],
            ['service' => 'late', 'template' => 'late.html.twig', 'wide' => false, 'permission' => null],
        ], $container->getDefinition(DashboardRenderer::class)->getArgument('$widgets'));
    }

    public function testWidgetMustImplementTheInterface(): void
    {
        $container = $this->container();
        $this->widget($container, 'wrong', \stdClass::class, ['template' => 'x.html.twig']);

        $this->expectException(\LogicException::class);
        $this->expectExceptionMessage('"wrong" has #[AsDashboardWidget] but does not implement');
        new DashboardPass()->process($container);
    }

    public function testWidgetNeedsATemplate(): void
    {
        $container = $this->container();
        $this->widget($container, 'blank', AdminNote::class, ['template' => '']);

        $this->expectException(\LogicException::class);
        $this->expectExceptionMessage('needs a template');
        new DashboardPass()->process($container);
    }

    private function container(): ContainerBuilder
    {
        $container = new ContainerBuilder();
        $container->setDefinition(DashboardRenderer::class, new Definition(DashboardRenderer::class));

        return $container;
    }

    /**
     * @param class-string         $class
     * @param array<string, mixed> $tag
     */
    private function widget(ContainerBuilder $container, string $id, string $class, array $tag): void
    {
        $container->setDefinition($id, new Definition($class))->addTag(DashboardPass::TAG, $tag);
    }
}

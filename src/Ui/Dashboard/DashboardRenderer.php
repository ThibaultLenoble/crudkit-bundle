<?php

declare(strict_types=1);

namespace CrudKit\Bundle\Ui\Dashboard;

use Psr\Container\ContainerInterface;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;
use Twig\Attribute\AsTwigFunction;
use Twig\Environment;

/**
 * Renders the visible widgets in their order, as bento tiles.
 */
final class DashboardRenderer
{
    /**
     * @param list<array{service: string, template: string, wide: bool, permission: ?string}> $widgets set by DashboardPass, in order
     */
    public function __construct(
        private readonly ContainerInterface $services,
        private readonly AuthorizationCheckerInterface $authorizationChecker,
        private readonly array $widgets = [],
    ) {
    }

    #[AsTwigFunction('core_dashboard', needsEnvironment: true, isSafe: ['html'])]
    public function render(Environment $twig): string
    {
        $tiles = [];
        foreach ($this->widgets as $widget) {
            if (null !== $widget['permission'] && !$this->authorizationChecker->isGranted($widget['permission'])) {
                continue;
            }
            $service = $this->services->get($widget['service']);
            $context = $service instanceof DashboardWidgetInterface ? $service->context() : null;
            if (null !== $context) {
                $tiles[] = ['template' => $widget['template'], 'wide' => $widget['wide'], 'context' => $context];
            }
        }

        // Autoescaped templates: each tile is included by the grid template
        return [] === $tiles ? '' : $twig->render('@CrudKit/dashboard/_widgets.html.twig', ['tiles' => $tiles]);
    }
}

<?php

declare(strict_types=1);

namespace Tlenoble\CoreBundle\Twig\Ui;

use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\RequestStack;
use Tlenoble\CoreBundle\Controller\Ui\ThemeController;
use Tlenoble\CoreBundle\Ui\Menu\MenuBuilder;
use Tlenoble\CoreBundle\Ui\Menu\MenuGroup;
use Twig\Attribute\AsTwigFunction;

/**
 * Helpers of the back-office layout.
 */
final readonly class LayoutExtension
{
    /**
     * Stylesheets of the layout, in cascade order (the layers are declared by the first one).
     */
    public const array STYLESHEETS = [
        'layers', 'reset', 'tokens', 'base', 'layout',
        'components/icon', 'components/button', 'components/badge', 'components/card', 'components/page-header',
        'components/flash', 'components/menu', 'components/sidebar', 'components/sidebar-folded', 'components/table', 'components/filters',
        'components/combo', 'components/details',
        'components/form', 'components/modal', 'components/empty', 'components/codes', 'components/api',
        'utilities',
    ];

    /**
     * @param array{name: string, logo: ?string, color: string} $brand
     */
    public function __construct(
        private MenuBuilder $menu,
        private RequestStack $requestStack,
        #[Autowire(param: 'tlenoble_core.brand')]
        private array $brand,
    ) {
    }

    /**
     * @return list<MenuGroup>
     */
    #[AsTwigFunction('core_menu')]
    public function menu(): array
    {
        return $this->menu->groups();
    }

    /**
     * @return array{name: string, logo: ?string, color: string}
     */
    #[AsTwigFunction('core_brand')]
    public function brand(): array
    {
        return $this->brand;
    }

    /**
     * Theme chosen by the user ("light", "dark"), or "auto" to follow the system.
     */
    #[AsTwigFunction('core_theme')]
    public function theme(): string
    {
        $theme = $this->requestStack->getCurrentRequest()?->cookies->get(ThemeController::COOKIE);

        return \in_array($theme, ThemeController::THEMES, true) ? $theme : 'auto';
    }

    /**
     * Whether the user folded the menu to its icons.
     */
    #[AsTwigFunction('core_menu_folded')]
    public function menuFolded(): bool
    {
        return 'folded' === $this->requestStack->getCurrentRequest()?->cookies->get(ThemeController::MENU_COOKIE);
    }

    /**
     * @return list<string> asset paths
     */
    #[AsTwigFunction('core_stylesheets')]
    public function stylesheets(): array
    {
        return array_map(static fn (string $name): string => 'tlenoble_core/styles/' . $name . '.css', self::STYLESHEETS);
    }

    /**
     * @return list<string> asset paths of the ES modules (progressive enhancement: every page works without them)
     */
    #[AsTwigFunction('core_scripts')]
    public function scripts(): array
    {
        return ['tlenoble_core/scripts/display.js', 'tlenoble_core/scripts/autocomplete.js'];
    }
}

<?php

declare(strict_types=1);

namespace CrudKit\Bundle\Twig\Ui;

use CrudKit\Bundle\Controller\Ui\ThemeController;
use CrudKit\Bundle\Ui\Menu\MenuBuilder;
use CrudKit\Bundle\Ui\Menu\MenuGroup;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\RequestStack;
use Twig\Attribute\AsTwigFunction;

/**
 * Helpers of the back-office layout.
 */
final class LayoutExtension
{
    /**
     * Stylesheets of the layout, in cascade order (the layers are declared by the first one).
     */
    public const array STYLESHEETS = [
        'layers', 'reset', 'tokens', 'base', 'layout',
        'components/icon', 'components/button', 'components/badge', 'components/card', 'components/page-header',
        'components/flash', 'components/menu', 'components/sidebar', 'components/table', 'components/filters',
        'components/combo', 'components/details',
        'components/form', 'components/modal', 'components/empty', 'components/codes', 'components/vault', 'components/api', 'components/motion',
        'utilities',
    ];

    /**
     * @param array{name: string, logo: ?string, color: string} $brand
     */
    public function __construct(
        private readonly MenuBuilder $menu,
        private readonly RequestStack $requestStack,
        #[Autowire(param: 'crud_kit.brand')]
        private readonly array $brand,
        #[Autowire(param: 'crud_kit.vault.enabled')]
        private readonly bool $vault,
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
     * @return list<string> asset paths
     */
    #[AsTwigFunction('core_stylesheets')]
    public function stylesheets(): array
    {
        return array_map(static fn (string $name): string => 'crud_kit/styles/' . $name . '.css', self::STYLESHEETS);
    }

    #[AsTwigFunction('core_vault_enabled')]
    public function vaultEnabled(): bool
    {
        return $this->vault;
    }

    /**
     * @return list<string> asset paths of the ES modules (progressive enhancement: every page works without them, but the vault)
     */
    #[AsTwigFunction('core_scripts')]
    public function scripts(): array
    {
        return ['crud_kit/scripts/display.js', 'crud_kit/scripts/autocomplete.js', 'crud_kit/scripts/tags.js', ...$this->vault ? ['crud_kit/scripts/vault.js'] : []];
    }
}

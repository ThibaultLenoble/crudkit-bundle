<?php

declare(strict_types=1);

namespace Tlenoble\CoreBundle\Ui\Menu;

use Symfony\Component\DependencyInjection\Attribute\AutowireIterator;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;
use Symfony\Contracts\Service\ResetInterface;
use Symfony\Contracts\Translation\TranslatorInterface;
use Tlenoble\CoreBundle\Resource\Action;
use Tlenoble\CoreBundle\Resource\ResourceRegistry;
use Tlenoble\CoreBundle\Resource\ResourceSubject;

/**
 * The admin menu of the current user: every resource, the #[AsMenuItem] actions (compiled by
 * MenuPass) and the providers, kept only when the voters grant them. Built once per request.
 */
final class MenuBuilder implements ResetInterface
{
    /** @var list<MenuGroup>|null */
    private ?array $groups = null;

    /**
     * @param list<array{label: string, route: string, group: string, order: int, icon: ?string, permission: ?string, translationDomain: string, activeRoutePrefix: ?string}> $items     from #[AsMenuItem]
     * @param iterable<MenuProviderInterface>                                                                                                                                 $providers
     */
    public function __construct(
        private readonly ResourceRegistry $registry,
        private readonly AuthorizationCheckerInterface $authorizationChecker,
        private readonly UrlGeneratorInterface $urlGenerator,
        private readonly TranslatorInterface $translator,
        private readonly RequestStack $requestStack,
        #[AutowireIterator(MenuProviderInterface::TAG)]
        private readonly iterable $providers = [],
        private readonly array $items = [],
    ) {
    }

    /**
     * @return list<MenuGroup>
     */
    public function groups(): array
    {
        return $this->groups ??= $this->build();
    }

    public function reset(): void
    {
        $this->groups = null;
    }

    /**
     * @return list<MenuGroup>
     */
    private function build(): array
    {
        $items = [];
        foreach ($this->registry->names() as $name) {
            $definition = $this->registry->get($name);
            $menu = $definition->getMenu();
            if ($menu['visible'] && $definition->hasAction(Action::Index)) {
                $items[] = new MenuItem(
                    'resource.' . $name . '.label',
                    $definition->routeName(Action::Index),
                    group: $menu['group'],
                    order: $menu['order'],
                    icon: $menu['icon'],
                    permission: Action::Index->attribute(),
                    subject: new ResourceSubject($definition),
                    activeRoutePrefix: 'core_' . $name . '_',
                );
            }
        }
        foreach ($this->items as $item) {
            $items[] = new MenuItem(
                $item['label'],
                $item['route'],
                group: $item['group'],
                order: $item['order'],
                icon: $item['icon'],
                permission: $item['permission'],
                translationDomain: $item['translationDomain'],
                activeRoutePrefix: $item['activeRoutePrefix'],
            );
        }
        foreach ($this->providers as $provider) {
            array_push($items, ...$provider->items());
        }

        $route = $this->requestStack->getCurrentRequest()?->attributes->get('_route');
        $byGroup = [];
        foreach ($items as $item) {
            if (null !== $item->permission && !$this->authorizationChecker->isGranted($item->permission, $item->subject)) {
                continue;
            }
            $byGroup[$item->group][] = $item;
        }

        $groups = [];
        foreach ($byGroup as $name => $groupItems) {
            usort($groupItems, static fn (MenuItem $a, MenuItem $b): int => [$a->order, $a->label] <=> [$b->order, $b->label]);
            $entries = [];
            foreach ($groupItems as $item) {
                $entries[] = [
                    'item' => $item,
                    'label' => $this->label($item->label, $item->translationDomain, $item->route),
                    'url' => $this->urlGenerator->generate($item->route, $item->routeParameters),
                    'current' => \is_string($route) && ($route === $item->route || (null !== $item->activeRoutePrefix && str_starts_with($route, $item->activeRoutePrefix))),
                ];
            }
            // A group comes where its first entry would
            $order = min(array_map(static fn (MenuItem $item): int => $item->order, $groupItems));
            $groups[] = [$order, new MenuGroup((string) $name, $this->label('menu.group.' . $name, 'resources', (string) $name), $entries)];
        }
        usort($groups, static fn (array $a, array $b): int => [$a[0], $a[1]->name] <=> [$b[0], $b[1]->name]);

        return array_column($groups, 1);
    }

    private function label(string $key, string $domain, string $fallback): string
    {
        $label = $this->translator->trans($key, [], $domain);
        if ($label !== $key) {
            return $label;
        }

        // A plain text label ("Sales reports") is shown as written
        $parts = explode('.', $key);
        if (1 === \count($parts)) {
            return $key;
        }

        // An untranslated key ("resource.product.label", "menu.group.catalog"): its meaningful part
        $last = array_pop($parts);
        $fallback = 'label' === $last ? (array_pop($parts) ?? $fallback) : $last;

        return ucfirst(str_replace('_', ' ', $fallback));
    }
}

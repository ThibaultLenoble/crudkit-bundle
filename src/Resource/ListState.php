<?php

declare(strict_types=1);

namespace Tlenoble\CoreBundle\Resource;

use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

/**
 * Remembers, in the session, the page, sort and search of the last list seen for each
 * resource, so that "back to the list", cancel and the redirects after a save or a delete
 * return to it. The values are read back through ListQuery: bounded and validated again.
 */
class ListState
{
    private const string KEY = 'core.list.';

    public function __construct(
        private readonly RequestStack $requestStack,
        private readonly UrlGeneratorInterface $urlGenerator,
    ) {
    }

    public function remember(ResourceDefinition $definition, ListQuery $query): void
    {
        $request = $this->requestStack->getCurrentRequest();
        if (!$request instanceof Request || !$request->hasSession()) {
            return;
        }
        $session = $request->getSession();

        $parameters = $query->toParameters();
        if ([] === $parameters) {
            $session->remove(self::KEY . $definition->getName());
        } else {
            $session->set(self::KEY . $definition->getName(), $parameters);
        }
    }

    public function url(ResourceDefinition $definition): string
    {
        return $this->urlGenerator->generate($definition->routeName(Action::Index), $this->parameters($definition));
    }

    /**
     * @return array<string, int|string|array<string, string|array<string>>>
     */
    public function parameters(ResourceDefinition $definition): array
    {
        $request = $this->requestStack->getCurrentRequest();
        if (!$request instanceof Request || !$request->hasPreviousSession()) {
            return [];
        }
        $kept = $request->getSession()->get(self::KEY . $definition->getName());

        return \is_array($kept) ? ListQuery::fromParameters($kept)->toParameters() : [];
    }
}

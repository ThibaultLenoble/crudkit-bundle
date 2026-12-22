<?php

declare(strict_types=1);

namespace Tlenoble\CoreBundle\Resource;

use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;

/**
 * The searchable association of a resource, for whoever may list, create or edit it: the
 * filter of the list and the field of the form show the same items, nothing more.
 */
class AutocompleteSources
{
    public function __construct(
        private readonly ResourceRegistry $registry,
        private readonly AuthorizationCheckerInterface $authorizationChecker,
    ) {
    }

    /**
     * @param \Closure(ResourceDefinition): bool|null $exists more conditions for the resource to be reachable (the API flag...)
     *
     * @return array{class: class-string, label: string}
     *
     * @throws NotFoundHttpException unknown resource or association
     * @throws AccessDeniedException the caller may not use the resource
     */
    public function get(string $resource, string $property, ?\Closure $exists = null): array
    {
        if (!$this->registry->has($resource) || ($exists instanceof \Closure && !$exists($this->registry->get($resource)))) {
            throw new NotFoundHttpException();
        }
        $definition = $this->registry->get($resource);
        if (!$this->mayUse($definition)) {
            throw new AccessDeniedException();
        }

        return $definition->getAutocomplete($property) ?? throw new NotFoundHttpException();
    }

    public function mayUse(ResourceDefinition $definition): bool
    {
        $subject = new ResourceSubject($definition);

        return array_any(
            [Action::Index, Action::New, Action::Edit],
            fn (Action $action): bool => $definition->hasAction($action) && $this->authorizationChecker->isGranted($action->attribute(), $subject),
        );
    }
}

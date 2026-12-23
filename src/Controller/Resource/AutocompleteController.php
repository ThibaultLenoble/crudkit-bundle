<?php

declare(strict_types=1);

namespace Tlenoble\CoreBundle\Controller\Resource;

use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\Attribute\Target;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Exception\TooManyRequestsHttpException;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;
use Tlenoble\CoreBundle\Resource\Autocompleter;
use Tlenoble\CoreBundle\Resource\AutocompleteSources;

/**
 * Items of a searchable association of a resource, for its filter and its form field:
 * GET /autocomplete/{resource}/{property}?q=lam. Rate limited per user; open to whoever may
 * list, create or edit the resource; identifier and label of at most 20 items.
 */
final class AutocompleteController extends AbstractController
{
    public function __construct(
        private readonly AutocompleteSources $sources,
        private readonly Autocompleter $autocompleter,
        #[Target('tlenoble_core_autocomplete.limiter')]
        private readonly RateLimiterFactoryInterface $limiter,
    ) {
    }

    public function __invoke(Request $request, string $resource, string $property): JsonResponse
    {
        // Rate limit first: refusals count too
        $limit = $this->limiter->create($this->getUser()?->getUserIdentifier() ?? (string) $request->getClientIp())->consume();
        if (!$limit->isAccepted()) {
            throw new TooManyRequestsHttpException(max(1, $limit->getRetryAfter()->getTimestamp() - time()));
        }
        $source = $this->sources->get($resource, $property);

        $query = $request->query->get('q', '');
        $response = new JsonResponse($this->autocompleter->search($source, \is_string($query) ? $query : ''));
        $response->setPrivate();
        $response->headers->addCacheControlDirective('no-store');

        return $response;
    }
}

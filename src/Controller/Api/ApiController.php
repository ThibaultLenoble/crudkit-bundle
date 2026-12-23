<?php

declare(strict_types=1);

namespace Tlenoble\CoreBundle\Controller\Api;

use Doctrine\DBAL\Types\ConversionException;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\Persistence\ManagerRegistry;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\DependencyInjection\Attribute\Target;
use Symfony\Component\Form\FormError;
use Symfony\Component\Form\FormFactoryInterface;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\Form\FormTypeInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\HttpKernel\Exception\TooManyRequestsHttpException;
use Symfony\Component\HttpKernel\Exception\UnsupportedMediaTypeHttpException;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;
use Tlenoble\CoreBundle\Api\ApiNormalizer;
use Tlenoble\CoreBundle\Api\OpenApiFactory;
use Tlenoble\CoreBundle\EventListener\Api\ApiExceptionSubscriber;
use Tlenoble\CoreBundle\Form\Ui\FormSections;
use Tlenoble\CoreBundle\Resource\Action;
use Tlenoble\CoreBundle\Resource\Autocompleter;
use Tlenoble\CoreBundle\Resource\AutocompleteSources;
use Tlenoble\CoreBundle\Resource\ListQuery;
use Tlenoble\CoreBundle\Resource\ResourceDefinition;
use Tlenoble\CoreBundle\Resource\ResourceLister;
use Tlenoble\CoreBundle\Resource\ResourceRegistry;
use Tlenoble\CoreBundle\Resource\ResourceSubject;

/**
 * JSON API of the resources with ->api(): same voters, lister and form (so the same field
 * whitelist and validation) as the back-office. Stateless, rate limited per user.
 */
final class ApiController extends AbstractController
{
    private const int MAX_JSON_DEPTH = 32;

    public function __construct(
        private readonly ResourceRegistry $registry,
        private readonly ResourceLister $lister,
        private readonly ApiNormalizer $normalizer,
        private readonly ManagerRegistry $doctrine,
        #[Target('tlenoble_core_api.limiter')]
        private readonly RateLimiterFactoryInterface $limiter,
        private readonly OpenApiFactory $openApi,
        #[Autowire(param: 'tlenoble_core.api.role')]
        private readonly string $apiRole,
        private readonly AutocompleteSources $autocompleteSources,
        private readonly Autocompleter $autocompleter,
    ) {
    }

    /**
     * Items of a searchable association of a resource with an API: identifier and label.
     */
    public function autocomplete(Request $request, string $resource, string $property): JsonResponse
    {
        $this->guard();
        $source = $this->autocompleteSources->get($resource, $property, static fn (ResourceDefinition $definition): bool => $definition->hasApi());
        $query = $request->query->get('q', '');

        return $this->json($this->autocompleter->search($source, \is_string($query) ? $query : ''));
    }

    /**
     * OpenAPI document of what the caller may do, and nothing else.
     */
    public function openapi(): JsonResponse
    {
        $this->guard();

        return $this->json($this->openApi->create());
    }

    public function index(Request $request): JsonResponse
    {
        $definition = $this->definition($request);
        $this->denyAccessUnlessGranted(Action::Index->attribute(), new ResourceSubject($definition));

        return $this->json($this->normalizer->page($this->lister->list($definition, ListQuery::fromRequest($request))));
    }

    public function show(Request $request, string $id): JsonResponse
    {
        $definition = $this->definition($request);
        $item = $this->find($definition, $id);
        $this->denyAccessUnlessGranted(Action::Show->attribute(), new ResourceSubject($definition, $item));

        return $this->json($this->normalizer->item($definition, $item, $id));
    }

    public function new(Request $request): JsonResponse
    {
        $definition = $this->definition($request);
        $this->denyAccessUnlessGranted(Action::New->attribute(), new ResourceSubject($definition));

        $class = $definition->getEntityClass();
        $item = new $class();
        $form = $this->submit($definition, $item, $request, true);
        if (!$form->isValid()) {
            return $this->violations($form);
        }

        $entityManager = $this->entityManager($definition);
        $entityManager->persist($item);
        $entityManager->flush();

        $id = $this->identifier($entityManager, $item);
        $headers = $definition->hasAction(Action::Show) ? ['Location' => $this->generateUrl($definition->apiRouteName(Action::Show), ['id' => $id])] : [];

        return $this->json($this->normalizer->item($definition, $item, $id), Response::HTTP_CREATED, $headers);
    }

    public function edit(Request $request, string $id): JsonResponse
    {
        $definition = $this->definition($request);
        $item = $this->find($definition, $id);
        $this->denyAccessUnlessGranted(Action::Edit->attribute(), new ResourceSubject($definition, $item));

        // PATCH: fields missing from the payload keep their value
        $form = $this->submit($definition, $item, $request, false);
        if (!$form->isValid()) {
            return $this->violations($form);
        }

        $this->entityManager($definition)->flush();

        return $this->json($this->normalizer->item($definition, $item, $id));
    }

    public function delete(Request $request, string $id): Response
    {
        $definition = $this->definition($request);
        $item = $this->find($definition, $id);
        $this->denyAccessUnlessGranted(Action::Delete->attribute(), new ResourceSubject($definition, $item));

        $entityManager = $this->entityManager($definition);
        $entityManager->remove($item);
        $entityManager->flush();

        return new Response(status: Response::HTTP_NO_CONTENT);
    }

    /**
     * @param array<mixed> $headers
     * @param array<mixed> $context
     */
    protected function json(mixed $data, int $status = 200, array $headers = [], array $context = []): JsonResponse
    {
        $response = new JsonResponse($data, $status, $headers);
        $response->setPrivate();
        $response->headers->addCacheControlDirective('no-store');

        return $response;
    }

    private function definition(Request $request): ResourceDefinition
    {
        $this->guard();

        $name = $request->attributes->get('_core_api');
        if (!\is_string($name)) {
            throw new NotFoundHttpException();
        }

        $definition = $this->registry->get($name);
        if (!$definition->hasApi()) {
            throw new NotFoundHttpException();
        }

        return $definition;
    }

    /**
     * Rate limit first (refusals count too), then the API role, before anything about resources.
     */
    private function guard(): void
    {
        $this->throttle();
        if (!$this->isGranted($this->apiRole)) {
            throw $this->createAccessDeniedException();
        }
    }

    private function throttle(): void
    {
        $limit = $this->limiter->create($this->getUser()?->getUserIdentifier() ?? 'anonymous')->consume();
        if (!$limit->isAccepted()) {
            throw new TooManyRequestsHttpException(max(1, $limit->getRetryAfter()->getTimestamp() - time()));
        }
    }

    /**
     * @return FormInterface<mixed>
     */
    private function submit(ResourceDefinition $definition, object $item, Request $request, bool $clearMissing): FormInterface
    {
        if ('json' !== $request->getContentTypeFormat()) {
            throw new UnsupportedMediaTypeHttpException('Send application/json.');
        }

        try {
            $data = json_decode($request->getContent(), true, self::MAX_JSON_DEPTH, \JSON_THROW_ON_ERROR | \JSON_BIGINT_AS_STRING);
        } catch (\JsonException) {
            throw new BadRequestHttpException('Malformed JSON.');
        }
        if (!\is_array($data) || array_is_list($data) && [] !== $data) {
            throw new BadRequestHttpException('Send a JSON object.');
        }

        $formType = $definition->getFormType();
        if (null === $formType || !is_a($formType, FormTypeInterface::class, true)) {
            throw new NotFoundHttpException();
        }

        // Authenticated by a token in a header, never by a cookie: no CSRF possible, none needed
        $factory = $this->container->get('form.factory');
        if (!$factory instanceof FormFactoryInterface) {
            throw new \LogicException('The form factory is missing.');
        }
        $form = $factory->createNamed('', $formType, $item, ['csrf_protection' => false]);
        // Fields are sent flat: sections of the form only lay it out
        $form->submit(FormSections::nest($form, self::scalarsToStrings($data)), $clearMissing);

        return $form;
    }

    /**
     * Forms expect submitted values as strings, the way a browser sends them.
     *
     * @param array<mixed> $data
     *
     * @return array<mixed>
     */
    private static function scalarsToStrings(array $data): array
    {
        foreach ($data as $key => $value) {
            $data[$key] = match (true) {
                \is_array($value) => self::scalarsToStrings($value),
                true === $value => '1',
                false === $value => null,
                \is_int($value), \is_float($value) => (string) $value,
                default => $value,
            };
        }

        return $data;
    }

    /**
     * @param FormInterface<mixed> $form
     */
    private function violations(FormInterface $form): JsonResponse
    {
        $violations = [];
        foreach ($form->getErrors(true) as $error) {
            if ($error instanceof FormError) {
                $violations[] = ['field' => $error->getOrigin()?->getName() ?? '', 'message' => $error->getMessage()];
            }
        }

        return ApiExceptionSubscriber::problem(Response::HTTP_UNPROCESSABLE_ENTITY, extra: ['violations' => $violations]);
    }

    private function find(ResourceDefinition $definition, string $id): object
    {
        try {
            $item = $this->entityManager($definition)->find($definition->getEntityClass(), $id);
        } catch (ConversionException) {
            $item = null;
        }

        return $item ?? throw new NotFoundHttpException();
    }

    private function identifier(EntityManagerInterface $entityManager, object $item): string
    {
        $id = $this->normalizer->value($entityManager->getUnitOfWork()->getSingleIdentifierValue($item));

        return \is_scalar($id) ? (string) $id : '';
    }

    private function entityManager(ResourceDefinition $definition): EntityManagerInterface
    {
        $entityManager = $this->doctrine->getManagerForClass($definition->getEntityClass());
        if (!$entityManager instanceof EntityManagerInterface) {
            throw new \LogicException(\sprintf('%s is not a Doctrine ORM entity.', $definition->getEntityClass()));
        }

        return $entityManager;
    }
}

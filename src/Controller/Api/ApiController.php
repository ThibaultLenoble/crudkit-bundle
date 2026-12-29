<?php

declare(strict_types=1);

namespace CrudKit\Bundle\Controller\Api;

use CrudKit\Bundle\Api\ApiNormalizer;
use CrudKit\Bundle\Api\OpenApiFactory;
use CrudKit\Bundle\Form\Ui\FormSections;
use CrudKit\Bundle\Resource\Action;
use CrudKit\Bundle\Resource\Autocompleter;
use CrudKit\Bundle\Resource\AutocompleteSources;
use CrudKit\Bundle\Resource\Bulk\BulkActions;
use CrudKit\Bundle\Resource\ItemOwnership;
use CrudKit\Bundle\Resource\ListQuery;
use CrudKit\Bundle\Resource\ResourceDefinition;
use CrudKit\Bundle\Resource\ResourceLister;
use CrudKit\Bundle\Resource\ResourceRegistry;
use CrudKit\Bundle\Resource\ResourceSubject;
use CrudKit\Bundle\Routing\Resource\ResourceRouteLoader;
use Doctrine\DBAL\Types\ConversionException;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\Persistence\ManagerRegistry;
use Symfony\Component\Form\FormFactoryInterface;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\Form\FormTypeInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * JSON API of the resources with ->api(): same voters, lister and form (so the same field
 * whitelist and validation) as the back-office. Stateless, rate limited per user.
 */
final class ApiController extends AbstractApiController
{
    public function __construct(
        private readonly ResourceRegistry $registry,
        private readonly ResourceLister $lister,
        private readonly ApiNormalizer $normalizer,
        private readonly ManagerRegistry $doctrine,
        private readonly OpenApiFactory $openApi,
        private readonly AutocompleteSources $autocompleteSources,
        private readonly Autocompleter $autocompleter,
        private readonly ItemOwnership $ownership,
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
        $this->ownership->assign($item);
        $form = $this->submit($definition, $item, self::payload($request), true);
        if (!$form->isValid()) {
            return self::violations($form);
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
        $form = $this->submit($definition, $item, self::payload($request), false);
        if (!$form->isValid()) {
            return self::violations($form);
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
     * {action, ids, values?}: an action of the list on many items, all or none. "edit" sets the
     * values of the bulkEdit() fields.
     */
    public function bulk(Request $request, BulkActions $actions): JsonResponse
    {
        $definition = $this->definition($request);
        $data = self::payload($request);
        $name = self::text($data, 'action');
        $bulk = $definition->getBulkActions()[$name] ?? throw new BadRequestHttpException('Unknown bulk action.');
        $items = $this->findMany($definition, self::texts($data, 'ids') ?? []);
        // Before "no item": the answer must not depend on what exists
        $this->denyAccessUnlessGranted($bulk['requires']->attribute(), ResourceSubject::anyItem($definition));
        foreach ($items as $item) {
            $this->denyAccessUnlessGranted($bulk['requires']->attribute(), new ResourceSubject($definition, $item));
        }

        $entityManager = $this->entityManager($definition);
        if ('edit' === $name) {
            $refusal = $this->bulkEdit($definition, $items, $data['values'] ?? null);
            if ($refusal instanceof JsonResponse) {
                return $refusal;
            }
        } elseif ('delete' === $name) {
            foreach ($items as $item) {
                $entityManager->remove($item);
            }
        } elseif ([] !== $items) {
            $actions->get($definition->getName(), $name)->execute($definition, $items);
        }
        $entityManager->flush();

        return $this->json(['count' => \count($items)]);
    }

    /**
     * @param list<object> $items
     */
    private function bulkEdit(ResourceDefinition $definition, array $items, mixed $values): ?JsonResponse
    {
        if (!\is_array($values) || [] === $values) {
            throw new BadRequestHttpException('"values" must be an object of the fields to change.');
        }
        if (($unexpected = self::unexpected($values, ...$definition->getBulkEditFields())) instanceof JsonResponse) {
            return $unexpected;
        }

        foreach ($items as $item) {
            $form = $this->submit($definition, $item, $values, false);
            if (!$form->isValid()) {
                // The values were set on managed items: a later flush must not save them
                foreach ($items as $changed) {
                    $this->entityManager($definition)->refresh($changed);
                }

                return self::violations($form);
            }
        }

        return null;
    }

    /**
     * Items in one query. Unknown identifiers are left out (deleted meanwhile).
     *
     * @param list<string> $ids
     *
     * @return list<object>
     */
    private function findMany(ResourceDefinition $definition, array $ids): array
    {
        if (\count($ids) > ResourceDefinition::MAX_PER_PAGE) {
            throw new BadRequestHttpException(\sprintf('At most %d items at once.', ResourceDefinition::MAX_PER_PAGE));
        }
        if (!array_all($ids, static fn (string $id): bool => 1 === preg_match('/^(?:' . ResourceRouteLoader::ID_REQUIREMENT . ')$/', $id))) {
            throw new BadRequestHttpException('Malformed identifier.');
        }
        if ([] === $ids) {
            return [];
        }

        $entityManager = $this->entityManager($definition);
        $field = $entityManager->getClassMetadata($definition->getEntityClass())->getSingleIdentifierFieldName();
        try {
            $items = $entityManager->getRepository($definition->getEntityClass())->findBy([$field => array_values(array_unique($ids))]);
        } catch (ConversionException $e) {
            throw new BadRequestHttpException('Malformed identifier.', previous: $e);
        }

        return array_values(array_filter($items, $this->ownership->canRead(...)));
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
     * @param array<mixed> $data
     *
     * @return FormInterface<mixed>
     */
    private function submit(ResourceDefinition $definition, object $item, array $data, bool $clearMissing): FormInterface
    {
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

    private function find(ResourceDefinition $definition, string $id): object
    {
        try {
            $item = $this->entityManager($definition)->find($definition->getEntityClass(), $id);
        } catch (ConversionException) {
            $item = null;
        }

        if (null === $item || !$this->ownership->canRead($item)) {
            throw new NotFoundHttpException();
        }

        return $item;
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

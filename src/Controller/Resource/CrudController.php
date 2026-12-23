<?php

declare(strict_types=1);

namespace CrudKit\Bundle\Controller\Resource;

use CrudKit\Bundle\Resource\Action;
use CrudKit\Bundle\Resource\Bulk\BulkActions;
use CrudKit\Bundle\Resource\ListQuery;
use CrudKit\Bundle\Resource\ListState;
use CrudKit\Bundle\Resource\ResourceDefinition;
use CrudKit\Bundle\Resource\ResourceLister;
use CrudKit\Bundle\Resource\ResourceRegistry;
use CrudKit\Bundle\Resource\ResourceSubject;
use CrudKit\Bundle\Routing\Resource\ResourceRouteLoader;
use Doctrine\DBAL\Types\ConversionException;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\Persistence\ManagerRegistry;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Form\FormError;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\Form\FormTypeInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\PropertyAccess\PropertyAccessorInterface;
use Symfony\Component\Translation\TranslatableMessage;
use Symfony\Component\Validator\Validator\ValidatorInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Generic list, detail, creation, edition and deletion of every resource. To change one
 * resource, extend this class, override the protected hooks (createItem, save, remove...) and
 * point the definition at it with ->controller(). Every action checks its voter first.
 */
class CrudController extends AbstractController
{
    /** Items one bulk action may touch: a page of the list at most */
    public const int BULK_MAX = ResourceDefinition::MAX_PER_PAGE;

    public static function getSubscribedServices(): array
    {
        return [
            ...parent::getSubscribedServices(),
            ResourceRegistry::class,
            ResourceLister::class,
            'doctrine' => ManagerRegistry::class,
            ListState::class,
            BulkActions::class,
            'validator' => ValidatorInterface::class,
            'translator' => TranslatorInterface::class,
            'property_accessor' => PropertyAccessorInterface::class,
        ];
    }

    public function index(Request $request): Response
    {
        $definition = $this->definition($request);
        $this->denyAccessUnlessGranted(Action::Index->attribute(), new ResourceSubject($definition));

        $query = ListQuery::fromRequest($request);
        $page = $this->service(ResourceLister::class)->list($definition, $query);
        $this->service(ListState::class)->remember($definition, $query);

        return $this->privateResponse($this->render($definition->getTemplate(Action::Index), [
            'definition' => $definition,
            'page' => $page,
        ]));
    }

    public function show(Request $request, string $id): Response
    {
        $definition = $this->definition($request);
        $item = $this->find($definition, $id);
        $this->denyAccessUnlessGranted(Action::Show->attribute(), new ResourceSubject($definition, $item));

        return $this->privateResponse($this->render($definition->getTemplate(Action::Show), [
            'definition' => $definition,
            'item' => $item,
            'id' => $id,
        ]));
    }

    public function new(Request $request): Response
    {
        $definition = $this->definition($request);
        $this->denyAccessUnlessGranted(Action::New->attribute(), new ResourceSubject($definition));

        $item = $this->createItem($definition);
        $form = $this->buildForm($definition, $item);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $this->save($definition, $item, true);
            $this->addFlash('success', 'core.crud.flash.created');

            return $this->redirectAfterSave($definition, $item, Action::New);
        }

        return $this->privateResponse($this->render($definition->getTemplate(Action::New), [
            'definition' => $definition,
            'form' => $form,
        ], $this->formStatus($form)));
    }

    public function edit(Request $request, string $id): Response
    {
        $definition = $this->definition($request);
        $item = $this->find($definition, $id);
        $this->denyAccessUnlessGranted(Action::Edit->attribute(), new ResourceSubject($definition, $item));

        $form = $this->buildForm($definition, $item);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $this->save($definition, $item, false);
            $this->addFlash('success', 'core.crud.flash.updated');

            return $this->redirectAfterSave($definition, $item, Action::Edit);
        }

        return $this->privateResponse($this->render($definition->getTemplate(Action::Edit), [
            'definition' => $definition,
            'form' => $form,
            'item' => $item,
            'id' => $id,
        ], $this->formStatus($form)));
    }

    public function delete(Request $request, string $id): Response
    {
        $definition = $this->definition($request);
        $item = $this->find($definition, $id);
        $this->denyAccessUnlessGranted(Action::Delete->attribute(), new ResourceSubject($definition, $item));

        if (!$this->isCsrfTokenValid(self::deleteTokenId($definition, $id), $request->getPayload()->getString('_token'))) {
            throw $this->createAccessDeniedException('Invalid CSRF token.');
        }

        $this->remove($definition, $item);
        $this->addFlash('success', 'core.crud.flash.deleted');

        return $this->redirect($this->service(ListState::class)->url($definition), Response::HTTP_SEE_OTHER);
    }

    /**
     * Action on the items checked in the list. The first POST shows a confirmation (or the form of
     * a bulk edit), the second one does it. Every item must be granted the action the bulk action
     * requires, or nothing is done.
     */
    public function bulk(Request $request): Response
    {
        $definition = $this->definition($request);
        $payload = $request->getPayload();
        if (!$this->isCsrfTokenValid(self::bulkTokenId($definition), $payload->getString('_token'))) {
            throw $this->createAccessDeniedException('Invalid CSRF token.');
        }

        $name = $payload->getString('action');
        $bulk = $definition->getBulkActions()[$name] ?? throw new BadRequestHttpException('Unknown bulk action.');
        $items = $this->findMany($definition, $payload->all('ids'));
        if ([] === $items) {
            $this->addFlash('error', 'core.crud.bulk.none');

            return $this->redirect($this->service(ListState::class)->url($definition), Response::HTTP_SEE_OTHER);
        }
        foreach ($items as $item) {
            $this->denyAccessUnlessGranted($bulk['requires']->attribute(), new ResourceSubject($definition, $item));
        }

        if ('edit' === $name) {
            return $this->bulkEdit($request, $definition, $items);
        }
        if (!$payload->getBoolean('confirm')) {
            return $this->privateResponse($this->render('@CrudKit/crud/bulk_confirm.html.twig', [
                'definition' => $definition,
                'name' => $name,
                'bulk' => $bulk,
                'items' => $items,
                'ids' => $this->ids($definition, $items),
            ]));
        }

        if ('delete' === $name) {
            $this->removeMany($definition, $items);
            $message = 'core.crud.bulk.deleted';
        } else {
            $this->service(BulkActions::class)->get($definition->getName(), $name)->execute($definition, $items);
            $this->saveMany($definition, $items);
            $message = 'core.crud.bulk.done';
        }
        $this->addFlash('success', new TranslatableMessage($message, ['%count%' => \count($items)], 'CrudKit'));

        return $this->redirect($this->service(ListState::class)->url($definition), Response::HTTP_SEE_OTHER);
    }

    /**
     * CSRF token id of the bulk actions of a resource.
     */
    public static function bulkTokenId(ResourceDefinition $definition): string
    {
        return 'core-bulk-' . $definition->getName();
    }

    /**
     * CSRF token id of the delete form of one item.
     */
    public static function deleteTokenId(ResourceDefinition $definition, string $id): string
    {
        return 'core-delete-' . $definition->getName() . '-' . $id;
    }

    /**
     * New, empty item for the creation form. Override for entities with constructor arguments.
     */
    protected function createItem(ResourceDefinition $definition): object
    {
        $class = $definition->getEntityClass();

        return new $class();
    }

    /**
     * @return FormInterface<mixed>
     */
    protected function buildForm(ResourceDefinition $definition, object $item): FormInterface
    {
        $formType = $definition->getFormType() ?? throw new \LogicException(\sprintf(
            'Resource "%s" has no form type: call ->form() in its definition, or disable the new and edit actions.',
            $definition->getName(),
        ));
        if (!is_a($formType, FormTypeInterface::class, true)) {
            throw new \LogicException(\sprintf('"%s" is not a form type.', $formType));
        }

        return $this->createForm($formType, $item);
    }

    protected function save(ResourceDefinition $definition, object $item, bool $isNew): void
    {
        $entityManager = $this->entityManager($definition);
        if ($isNew) {
            $entityManager->persist($item);
        }
        $entityManager->flush();
    }

    /**
     * Items changed by a bulk edit or an application bulk action: one flush. Override it with
     * save() when saving does more than a flush.
     *
     * @param list<object> $items
     */
    protected function saveMany(ResourceDefinition $definition, array $items): void
    {
        $this->entityManager($definition)->flush();
    }

    /**
     * Items of a bulk delete: one flush. Override it with remove() (a soft delete, say).
     *
     * @param list<object> $items
     */
    protected function removeMany(ResourceDefinition $definition, array $items): void
    {
        $entityManager = $this->entityManager($definition);
        foreach ($items as $item) {
            $entityManager->remove($item);
        }
        $entityManager->flush();
    }

    protected function remove(ResourceDefinition $definition, object $item): void
    {
        $entityManager = $this->entityManager($definition);
        $entityManager->remove($item);
        $entityManager->flush();
    }

    /**
     * The page chosen by ->redirectAfter() (the detail by default), if open to the user; the list
     * as it was left otherwise.
     */
    protected function redirectAfterSave(ResourceDefinition $definition, object $item, Action $form = Action::Edit): Response
    {
        $target = $definition->getRedirectAfter($form);
        if (Action::Index !== $target && $definition->hasAction($target)) {
            $subject = $target->needsSubject() ? new ResourceSubject($definition, $item) : new ResourceSubject($definition);
            $id = $this->entityManager($definition)->getUnitOfWork()->getSingleIdentifierValue($item);
            if ($this->isGranted($target->attribute(), $subject) && (\is_scalar($id) || $id instanceof \Stringable)) {
                $parameters = $target->needsSubject() ? ['id' => (string) $id] : [];

                return $this->redirectToRoute($definition->routeName($target), $parameters, Response::HTTP_SEE_OTHER);
            }
        }

        return $this->redirect($this->service(ListState::class)->url($definition), Response::HTTP_SEE_OTHER);
    }

    protected function definition(Request $request): ResourceDefinition
    {
        $name = $request->attributes->get('_core_resource');
        if (!\is_string($name)) {
            throw new NotFoundHttpException('No resource on this route.');
        }

        return $this->service(ResourceRegistry::class)->get($name);
    }

    /**
     * @throws NotFoundHttpException for an unknown or malformed identifier
     */
    protected function find(ResourceDefinition $definition, string $id): object
    {
        try {
            $item = $this->entityManager($definition)->find($definition->getEntityClass(), $id);
        } catch (ConversionException) {
            $item = null;
        }

        return $item ?? throw $this->createNotFoundException();
    }

    /**
     * Items of a bulk action, in one query. Unknown identifiers are left out (deleted meanwhile).
     *
     * @param array<mixed> $ids
     *
     * @return list<object>
     *
     * @throws BadRequestHttpException for more than BULK_MAX identifiers or a malformed one
     */
    protected function findMany(ResourceDefinition $definition, array $ids): array
    {
        if (\count($ids) > self::BULK_MAX) {
            throw new BadRequestHttpException(\sprintf('At most %d items at once.', self::BULK_MAX));
        }
        foreach ($ids as $id) {
            if (!\is_string($id) || 1 !== preg_match('/^(?:' . ResourceRouteLoader::ID_REQUIREMENT . ')$/', $id)) {
                throw new BadRequestHttpException('Malformed identifier.');
            }
        }
        if ([] === $ids) {
            return [];
        }

        $entityManager = $this->entityManager($definition);
        $field = $entityManager->getClassMetadata($definition->getEntityClass())->getSingleIdentifierFieldName();

        try {
            return array_values($entityManager->getRepository($definition->getEntityClass())->findBy([$field => array_values(array_unique($ids))]));
        } catch (ConversionException) {
            throw new BadRequestHttpException('Malformed identifier.');
        }
    }

    protected function entityManager(ResourceDefinition $definition): EntityManagerInterface
    {
        $entityManager = $this->service(ManagerRegistry::class, 'doctrine')->getManagerForClass($definition->getEntityClass());
        if (!$entityManager instanceof EntityManagerInterface) {
            throw new \LogicException(\sprintf('%s is not a Doctrine ORM entity.', $definition->getEntityClass()));
        }

        return $entityManager;
    }

    /**
     * The resource form reduced to the bulkEdit() fields, each one with a "change this field"
     * box: only the boxes checked are applied, to every item, which must all stay valid.
     *
     * @param list<object> $items
     */
    private function bulkEdit(Request $request, ResourceDefinition $definition, array $items): Response
    {
        $form = $this->buildBulkForm($definition);
        $form->handleRequest($request);

        $chosen = $request->getPayload()->all('apply');
        $apply = array_values(array_filter($definition->getBulkEditFields(), static fn (string $field): bool => \in_array($field, $chosen, true)));

        if ($form->isSubmitted()) {
            $fields = array_map(static fn (string $field): FormInterface => self::child($form, $field) ?? throw new \LogicException('Missing field.'), $apply);
            if ([] === $apply) {
                $form->addError(new FormError($this->translate('core.crud.bulk.nothing')));
            } elseif ([] === iterator_to_array($form->getErrors()) && array_all($fields, static fn (FormInterface $field): bool => $field->isValid())) {
                $errors = $this->applyBulkEdit($definition, $items, $fields);
                if ([] === $errors) {
                    $this->saveMany($definition, $items);
                    $this->addFlash('success', new TranslatableMessage('core.crud.bulk.updated', ['%count%' => \count($items)], 'CrudKit'));

                    return $this->redirect($this->service(ListState::class)->url($definition), Response::HTTP_SEE_OTHER);
                }
                // The values were set on managed items: a later flush must not save them
                $entityManager = $this->entityManager($definition);
                foreach ($items as $item) {
                    $entityManager->refresh($item);
                }
                foreach ($errors as $error) {
                    $form->addError(new FormError($error));
                }
            }
        }

        return $this->privateResponse($this->render('@CrudKit/crud/bulk_edit.html.twig', [
            'definition' => $definition,
            'form' => $form,
            'items' => $items,
            'ids' => $this->ids($definition, $items),
            'apply' => $apply,
        ], $form->isSubmitted() ? new Response(status: Response::HTTP_UNPROCESSABLE_ENTITY) : null));
    }

    /**
     * @return FormInterface<mixed>
     */
    private function buildBulkForm(ResourceDefinition $definition): FormInterface
    {
        $formType = $definition->getFormType();
        if (null === $formType || !is_a($formType, FormTypeInterface::class, true)) {
            throw new \LogicException(\sprintf('Resource "%s" needs a form type for bulkEdit().', $definition->getName()));
        }

        // No item behind the form: the values are read from its fields, then set on each item
        $form = $this->createForm($formType, null, ['empty_data' => null]);
        self::keepOnly($form, $definition->getBulkEditFields());
        foreach ($definition->getBulkEditFields() as $field) {
            if (!self::child($form, $field) instanceof FormInterface) {
                throw new \LogicException(\sprintf('Resource "%s": bulkEdit() field "%s" is not a field of %s.', $definition->getName(), $field, $formType));
            }
        }

        return $form;
    }

    /**
     * Sets the chosen values on every item and validates them.
     *
     * @param list<object>               $items
     * @param list<FormInterface<mixed>> $fields
     *
     * @return list<string> errors, "item: message"; none when every item stays valid
     */
    private function applyBulkEdit(ResourceDefinition $definition, array $items, array $fields): array
    {
        // The framework one: its property paths are cached
        $accessor = $this->service(PropertyAccessorInterface::class, 'property_accessor');
        $validator = $this->service(ValidatorInterface::class, 'validator');
        $ids = $this->ids($definition, $items);
        $errors = [];
        foreach ($items as $index => $item) {
            foreach ($fields as $field) {
                $accessor->setValue($item, (string) ($field->getPropertyPath() ?? $field->getName()), $field->getData());
            }
            foreach ($validator->validate($item) as $violation) {
                $label = $item instanceof \Stringable ? (string) $item : '#' . ($ids[$index] ?? '');
                $errors[] = $label . ' — ' . $violation->getPropertyPath() . ' : ' . $violation->getMessage();
                if (\count($errors) >= 10) {
                    return $errors;
                }
            }
        }

        return $errors;
    }

    /**
     * @param list<object> $items
     *
     * @return list<string>
     */
    private function ids(ResourceDefinition $definition, array $items): array
    {
        $unitOfWork = $this->entityManager($definition)->getUnitOfWork();

        return array_map(static function (object $item) use ($unitOfWork): string {
            $id = $unitOfWork->getSingleIdentifierValue($item);

            return \is_scalar($id) || $id instanceof \Stringable ? (string) $id : '';
        }, $items);
    }

    /**
     * Removes the fields not listed; a section (inherit_data) stays while it holds one.
     *
     * @param FormInterface<mixed> $form
     * @param list<string>         $fields
     */
    private static function keepOnly(FormInterface $form, array $fields): void
    {
        foreach ($form->all() as $name => $child) {
            if (\in_array($name, $fields, true)) {
                continue;
            }
            if ($child->getConfig()->getInheritData() && $child->getConfig()->getCompound()) {
                self::keepOnly($child, $fields);
                if (\count($child) > 0) {
                    continue;
                }
            }
            $form->remove((string) $name);
        }
    }

    /**
     * A field of the form, inside a section or not.
     *
     * @param FormInterface<mixed> $form
     *
     * @phpstan-return FormInterface<mixed>|null
     */
    private static function child(FormInterface $form, string $name): ?FormInterface
    {
        if ($form->has($name)) {
            return $form->get($name);
        }
        foreach ($form->all() as $child) {
            if ($child->getConfig()->getInheritData() && ($found = self::child($child, $name)) instanceof FormInterface) {
                return $found;
            }
        }

        return null;
    }

    private function translate(string $key): string
    {
        return $this->service(TranslatorInterface::class, 'translator')->trans($key, [], 'CrudKit');
    }

    /**
     * @template T of object
     *
     * @param class-string<T> $class
     *
     * @return T
     */
    private function service(string $class, ?string $id = null): object
    {
        $id ??= $class;
        $service = $this->container->get($id);
        if (!$service instanceof $class) {
            throw new \LogicException(\sprintf('Service "%s" is not a %s.', $id, $class));
        }

        return $service;
    }

    /**
     * @param FormInterface<mixed> $form
     */
    private function formStatus(FormInterface $form): ?Response
    {
        return $form->isSubmitted() ? new Response(status: Response::HTTP_UNPROCESSABLE_ENTITY) : null;
    }

    /**
     * Back-office pages hold private data: never stored by a shared cache nor the browser history.
     */
    private function privateResponse(Response $response): Response
    {
        $response->setPrivate();
        $response->headers->addCacheControlDirective('no-store');

        return $response;
    }
}

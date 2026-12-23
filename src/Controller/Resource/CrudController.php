<?php

declare(strict_types=1);

namespace Tlenoble\CoreBundle\Controller\Resource;

use Doctrine\DBAL\Types\ConversionException;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\Persistence\ManagerRegistry;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\Form\FormTypeInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Tlenoble\CoreBundle\Resource\Action;
use Tlenoble\CoreBundle\Resource\ListQuery;
use Tlenoble\CoreBundle\Resource\ListState;
use Tlenoble\CoreBundle\Resource\ResourceDefinition;
use Tlenoble\CoreBundle\Resource\ResourceLister;
use Tlenoble\CoreBundle\Resource\ResourceRegistry;
use Tlenoble\CoreBundle\Resource\ResourceSubject;

/**
 * Generic list, detail, creation, edition and deletion of every resource. To change one
 * resource, extend this class, override the protected hooks (createItem, save, remove...) and
 * point the definition at it with ->controller(). Every action checks its voter first.
 */
class CrudController extends AbstractController
{
    public static function getSubscribedServices(): array
    {
        return [
            ...parent::getSubscribedServices(),
            ResourceRegistry::class,
            ResourceLister::class,
            'doctrine' => ManagerRegistry::class,
            ListState::class,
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

    protected function entityManager(ResourceDefinition $definition): EntityManagerInterface
    {
        $entityManager = $this->service(ManagerRegistry::class, 'doctrine')->getManagerForClass($definition->getEntityClass());
        if (!$entityManager instanceof EntityManagerInterface) {
            throw new \LogicException(\sprintf('%s is not a Doctrine ORM entity.', $definition->getEntityClass()));
        }

        return $entityManager;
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

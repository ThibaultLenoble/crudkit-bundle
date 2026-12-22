<?php

declare(strict_types=1);

namespace Tlenoble\CoreBundle\Controller;

use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Tlenoble\CoreBundle\Entity\AbstractUser;
use Tlenoble\CoreBundle\Entity\Role;
use Tlenoble\CoreBundle\Form\RoleType;
use Tlenoble\CoreBundle\Form\UserAccessType;
use Tlenoble\CoreBundle\Menu\AsMenuItem;
use Tlenoble\CoreBundle\Resource\ListQuery;
use Tlenoble\CoreBundle\Resource\ResourceDefinition;
use Tlenoble\CoreBundle\Resource\ResourceLister;
use Tlenoble\CoreBundle\Resource\ResourceRegistry;
use Tlenoble\CoreBundle\Security\Permission\SecurityChangeException;
use Tlenoble\CoreBundle\Security\Permission\SecurityManager;
use Tlenoble\CoreBundle\Security\Permission\SecurityModel;
use Tlenoble\CoreBundle\Security\Voter\ResourceVoter;

/**
 * Roles, permission matrix and user roles. Only for "core.security.manage".
 */
#[Route('/security', name: 'core_security_')]
#[IsGranted(SecurityModel::MANAGE)]
final class SecurityAdminController extends AbstractController
{
    /**
     * @param class-string<AbstractUser> $userClass
     */
    public function __construct(
        private readonly SecurityManager $manager,
        private readonly EntityManagerInterface $entityManager,
        private readonly ResourceRegistry $registry,
        private readonly ResourceLister $lister,
        private readonly TokenStorageInterface $tokenStorage,
        #[Autowire(param: 'tlenoble_core.user_class')]
        private readonly string $userClass,
    ) {
    }

    #[Route('/roles', name: 'roles', methods: ['GET'])]
    #[AsMenuItem(label: 'core.security.roles', group: 'administration', order: 900, icon: 'shield', permission: SecurityModel::MANAGE, translationDomain: 'TlenobleCore')]
    public function roles(): Response
    {
        $roles = $this->entityManager->getRepository(Role::class)->findBy([], ['code' => 'ASC']);

        return $this->noStore($this->render('@TlenobleCore/security_admin/roles.html.twig', ['roles' => $roles]));
    }

    #[Route('/roles/new', name: 'role_new', methods: ['GET', 'POST'])]
    public function newRole(Request $request): Response
    {
        return $this->roleForm($request, new Role(), true);
    }

    #[Route('/roles/{id}', name: 'role_edit', requirements: ['id' => Requirement::UUID], methods: ['GET', 'POST'])]
    public function editRole(Request $request, string $id): Response
    {
        return $this->roleForm($request, $this->role($id), false);
    }

    #[Route('/roles/{id}/delete', name: 'role_delete', requirements: ['id' => Requirement::UUID], methods: ['POST'])]
    public function deleteRole(Request $request, string $id): RedirectResponse
    {
        $role = $this->role($id);
        if (!$this->isCsrfTokenValid('core-security-role-delete-' . $id, $request->getPayload()->getString('_token'))) {
            throw $this->createAccessDeniedException('Invalid CSRF token.');
        }

        try {
            $this->manager->deleteRole($role);
            $this->addFlash('success', 'core.security.saved');
        } catch (SecurityChangeException $exception) {
            $this->addFlash('error', $exception->getMessage());
        }

        return $this->redirectToRoute('core_security_roles', status: Response::HTTP_SEE_OTHER);
    }

    #[Route('/permissions', name: 'permissions', methods: ['GET', 'POST'])]
    #[AsMenuItem(label: 'core.security.permissions', group: 'administration', order: 910, icon: 'key', permission: SecurityModel::MANAGE, translationDomain: 'TlenobleCore')]
    public function permissions(Request $request): Response
    {
        if ($request->isMethod('POST')) {
            if (!$this->isCsrfTokenValid('core-security-permissions', $request->getPayload()->getString('_token'))) {
                throw $this->createAccessDeniedException('Invalid CSRF token.');
            }

            try {
                $this->manager->savePermissions(self::grants($request), $this->token());
                $this->addFlash('success', 'core.security.saved');

                return $this->redirectToRoute('core_security_permissions', status: Response::HTTP_SEE_OTHER);
            } catch (SecurityChangeException $exception) {
                $this->addFlash('error', $exception->getMessage());
            }
        }

        $rows = [];
        $matrix = $this->manager->matrix();
        foreach ($this->registry->names() as $name) {
            $definition = $this->registry->get($name);
            foreach ($definition->getActions() as $action) {
                $permission = ResourceVoter::permission($definition, $action);
                $rows[] = ['permission' => $permission, 'definition' => $definition, 'action' => $action->value, 'roles' => $matrix[$permission] ?? []];
            }
        }
        $rows[] = ['permission' => SecurityModel::MANAGE, 'definition' => null, 'action' => 'manage', 'roles' => $matrix[SecurityModel::MANAGE] ?? []];

        return $this->noStore($this->render('@TlenobleCore/security_admin/permissions.html.twig', [
            'rows' => $rows,
            'roles' => $this->manager->assignableRoles(),
            'is_super_admin' => $this->isGranted(SecurityModel::SUPER_ADMIN),
        ], $request->isMethod('POST') ? new Response(status: Response::HTTP_UNPROCESSABLE_ENTITY) : null));
    }

    #[Route('/users', name: 'users', methods: ['GET'])]
    #[AsMenuItem(label: 'core.security.users', group: 'administration', order: 920, icon: 'users', permission: SecurityModel::MANAGE, translationDomain: 'TlenobleCore')]
    public function users(Request $request): Response
    {
        $definition = ResourceDefinition::create('user', $this->userClass)
            ->listField('email', sortable: true)
            ->listField('roles')
            ->listField('enabled', sortable: true)
            ->search('email')
            ->sortBy('email');

        return $this->noStore($this->render('@TlenobleCore/security_admin/users.html.twig', [
            'page' => $this->lister->list($definition, ListQuery::fromRequest($request)),
        ]));
    }

    #[Route('/users/{id}', name: 'user_edit', requirements: ['id' => Requirement::UUID], methods: ['GET', 'POST'])]
    public function editUser(Request $request, string $id): Response
    {
        $user = $this->entityManager->find($this->userClass, $id) ?? throw $this->createNotFoundException();
        $roles = $this->manager->assignableRoles();
        if ($this->isGranted(SecurityModel::SUPER_ADMIN)) {
            array_unshift($roles, SecurityModel::SUPER_ADMIN);
        }
        // A role the user holds stays visible even when it is unknown now
        $current = array_values(array_diff($user->getRoles(), ['ROLE_USER']));
        $roles = array_values(array_unique([...$roles, ...$current]));

        $form = $this->createForm(UserAccessType::class, ['roles' => $current, 'enabled' => $user->isEnabled()], ['roles' => $roles]);
        $form->handleRequest($request);
        $status = Response::HTTP_OK;
        if ($form->isSubmitted()) {
            $status = Response::HTTP_UNPROCESSABLE_ENTITY;
            if ($form->isValid()) {
                /** @var array{roles: list<string>, enabled: bool} $data */
                $data = $form->getData();
                try {
                    $this->manager->saveUser($user, $data['roles'], $data['enabled'], $this->token());
                    $this->addFlash('success', 'core.security.saved');

                    return $this->redirectToRoute('core_security_users', status: Response::HTTP_SEE_OTHER);
                } catch (SecurityChangeException $exception) {
                    $this->entityManager->refresh($user);
                    $this->addFlash('error', $exception->getMessage());
                }
            }
        }

        return $this->noStore($this->render('@TlenobleCore/security_admin/user_form.html.twig', ['user' => $user, 'form' => $form], new Response(status: $status)));
    }

    private function roleForm(Request $request, Role $role, bool $isNew): Response
    {
        $form = $this->createForm(RoleType::class, $role, ['is_new' => $isNew, 'roles' => $this->manager->assignableRoles()]);
        $form->handleRequest($request);
        $status = Response::HTTP_OK;
        if ($form->isSubmitted()) {
            $status = Response::HTTP_UNPROCESSABLE_ENTITY;
            if ($form->isValid()) {
                try {
                    $this->manager->saveRole($role);
                    $this->addFlash('success', 'core.security.saved');

                    return $this->redirectToRoute('core_security_roles', status: Response::HTTP_SEE_OTHER);
                } catch (SecurityChangeException $exception) {
                    $this->addFlash('error', $exception->getMessage());
                }
            }
        }

        return $this->noStore($this->render(
            '@TlenobleCore/security_admin/role_form.html.twig',
            ['role' => $role, 'form' => $form, 'is_new' => $isNew],
            new Response(status: $status),
        ));
    }

    private function role(string $id): Role
    {
        return $this->entityManager->find(Role::class, $id) ?? throw $this->createNotFoundException();
    }

    private function token(): TokenInterface
    {
        return $this->tokenStorage->getToken() ?? throw $this->createAccessDeniedException();
    }

    /**
     * @return array<string, list<string>>
     */
    private static function grants(Request $request): array
    {
        $grants = [];
        foreach ($request->getPayload()->all('grant') as $permission => $roles) {
            if (!\is_string($permission) || !\is_array($roles) || !array_is_list($roles) || [] !== array_filter($roles, static fn (mixed $role): bool => !\is_string($role))) {
                throw new BadRequestHttpException('Invalid permissions.');
            }
            /** @var list<string> $roles */
            $grants[$permission] = $roles;
        }

        return $grants;
    }

    private function noStore(Response $response): Response
    {
        $response->setPrivate();
        $response->headers->addCacheControlDirective('no-store');

        return $response;
    }
}

<?php

declare(strict_types=1);

namespace CrudKit\Bundle\Controller\Access;

use CrudKit\Bundle\Access\PermissionRegistry;
use CrudKit\Bundle\Access\SecurityChangeException;
use CrudKit\Bundle\Access\SecurityManager;
use CrudKit\Bundle\Access\SecurityModel;
use CrudKit\Bundle\Entity\Access\Role;
use CrudKit\Bundle\Entity\User\AbstractUser;
use CrudKit\Bundle\Form\Access\InviteUserType;
use CrudKit\Bundle\Form\Access\RoleType;
use CrudKit\Bundle\Form\Access\UserAccessType;
use CrudKit\Bundle\Resource\ListQuery;
use CrudKit\Bundle\Resource\ResourceDefinition;
use CrudKit\Bundle\Resource\ResourceLister;
use CrudKit\Bundle\Resource\ResourceRegistry;
use CrudKit\Bundle\Security\Resource\ResourceVoter;
use CrudKit\Bundle\Ui\Menu\AsMenuItem;
use CrudKit\Bundle\User\InvalidUserException;
use CrudKit\Bundle\User\UserInvitation;
use CrudKit\Bundle\User\UserManager;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\FormError;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Roles with their permissions, and user roles. Only for "core.security.manage".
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
        private readonly PermissionRegistry $permissions,
        private readonly UserManager $users,
        private readonly UserInvitation $invitation,
        #[Autowire(param: 'crud_kit.user_class')]
        private readonly string $userClass,
    ) {
    }

    #[Route('/roles', name: 'roles', methods: ['GET'])]
    #[AsMenuItem(
        label: 'core.security.roles',
        group: 'administration',
        order: 900,
        icon: 'shield',
        permission: SecurityModel::MANAGE,
        translationDomain: 'CrudKit',
        activeRoutePrefix: 'core_security_role',
    )]
    public function roles(): Response
    {
        $roles = $this->entityManager->getRepository(Role::class)->findBy([], ['code' => 'ASC']);
        // Roles declared in the configuration: their permissions are edited here too
        $codes = array_map(static fn (Role $role): string => $role->getCode(), $roles);
        $configRoles = array_values(array_diff($this->manager->assignableRoles(), $codes));

        return $this->noStore($this->render('@CrudKit/security_admin/roles.html.twig', ['roles' => $roles, 'config_roles' => $configRoles]));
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

    #[Route('/roles/config/{code}', name: 'role_config', requirements: ['code' => 'ROLE_[A-Z0-9_]{1,50}'], methods: ['GET', 'POST'])]
    public function configRole(Request $request, string $code): Response
    {
        $codes = array_map(static fn (Role $role): string => $role->getCode(), $this->entityManager->getRepository(Role::class)->findAll());
        if (!\in_array($code, $this->manager->assignableRoles(), true) || \in_array($code, $codes, true)) {
            throw $this->createNotFoundException();
        }

        // Unmapped field: its current value is given as data, like in the role form
        $form = $this->createFormBuilder(null, ['translation_domain' => 'CrudKit'])
            ->add('permissions', ChoiceType::class, [...$this->permissionOptions(), 'data' => $this->manager->permissionsOf($code)])
            ->getForm();
        $form->handleRequest($request);
        $status = Response::HTTP_OK;
        if ($form->isSubmitted()) {
            $status = Response::HTTP_UNPROCESSABLE_ENTITY;
            if ($form->isValid()) {
                try {
                    $this->manager->saveRolePermissions($code, self::selected($form->get('permissions')->getData()), $this->token());
                    $this->addFlash('success', 'core.security.saved');

                    return $this->redirectToRoute('core_security_roles', status: Response::HTTP_SEE_OTHER);
                } catch (SecurityChangeException $exception) {
                    $this->addFlash('error', $exception->getMessage());
                }
            }
        }

        return $this->noStore($this->render(
            '@CrudKit/security_admin/config_role.html.twig',
            ['code' => $code, 'form' => $form, 'permission_groups' => $this->permissionGroups()],
            new Response(status: $status),
        ));
    }

    #[Route('/users', name: 'users', methods: ['GET'])]
    #[AsMenuItem(
        label: 'core.security.users',
        group: 'administration',
        order: 920,
        icon: 'users',
        permission: SecurityModel::MANAGE,
        translationDomain: 'CrudKit',
        activeRoutePrefix: 'core_security_user',
    )]
    public function users(Request $request): Response
    {
        $definition = ResourceDefinition::create('user', $this->userClass)
            ->listField('email', sortable: true)
            ->listField('roles')
            ->listField('enabled', sortable: true)
            ->search('email')
            ->sortBy('email');

        return $this->noStore($this->render('@CrudKit/security_admin/users.html.twig', [
            'page' => $this->lister->list($definition, ListQuery::fromRequest($request)),
            'can_invite' => $this->invitation->isEnabled(),
        ]));
    }

    /**
     * Creates the account without a password and sends a link to choose it. The roles follow the
     * rules of the user page (ROLE_SUPER_ADMIN by a super admin only).
     */
    #[Route('/users/invite', name: 'user_invite', methods: ['GET', 'POST'])]
    public function inviteUser(Request $request): Response
    {
        if (!$this->invitation->isEnabled()) {
            throw $this->createNotFoundException('Invitations need crud_kit.password_reset.');
        }
        $roles = $this->manager->assignableRoles();
        if ($this->isGranted(SecurityModel::SUPER_ADMIN)) {
            array_unshift($roles, SecurityModel::SUPER_ADMIN);
        }

        $form = $this->createForm(InviteUserType::class, null, ['roles' => $roles]);
        $form->handleRequest($request);
        $status = Response::HTTP_OK;
        if ($form->isSubmitted()) {
            $status = Response::HTTP_UNPROCESSABLE_ENTITY;
            if ($form->isValid()) {
                /** @var array{email: string, roles: list<string>} $data */
                $data = $form->getData();
                try {
                    $user = $this->users->prepare($data['email']);
                    $this->manager->addUser($user, $data['roles'], $this->token());
                    $this->invitation->send($user);
                    $this->addFlash('success', 'core.invitation.sent');

                    return $this->redirectToRoute('core_security_users', status: Response::HTTP_SEE_OTHER);
                } catch (InvalidUserException $exception) {
                    // The address taken, mostly
                    foreach ($exception->violations as $violation) {
                        $form->get('email')->addError(new FormError((string) $violation->getMessage()));
                    }
                } catch (SecurityChangeException $exception) {
                    $this->addFlash('error', $exception->getMessage());
                }
            }
        }

        return $this->noStore($this->render('@CrudKit/security_admin/user_invite.html.twig', ['form' => $form], new Response(status: $status)));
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

        return $this->noStore($this->render('@CrudKit/security_admin/user_form.html.twig', ['user' => $user, 'form' => $form], new Response(status: $status)));
    }

    private function roleForm(Request $request, Role $role, bool $isNew): Response
    {
        $form = $this->createForm(RoleType::class, $role, [
            'is_new' => $isNew,
            'roles' => $this->manager->assignableRoles(),
            'permission_options' => $this->permissionOptions(),
            'granted' => $isNew ? [] : $this->manager->permissionsOf($role->getCode()),
        ]);
        $form->handleRequest($request);
        $status = Response::HTTP_OK;
        if ($form->isSubmitted()) {
            $status = Response::HTTP_UNPROCESSABLE_ENTITY;
            if ($form->isValid()) {
                try {
                    $this->manager->saveRole($role);
                    $this->manager->saveRolePermissions($role->getCode(), self::selected($form->get('permissions')->getData()), $this->token());
                    $this->addFlash('success', 'core.security.saved');

                    return $this->redirectToRoute('core_security_roles', status: Response::HTTP_SEE_OTHER);
                } catch (SecurityChangeException $exception) {
                    $this->addFlash('error', $exception->getMessage());
                }
            }
        }

        return $this->noStore($this->render(
            '@CrudKit/security_admin/role_form.html.twig',
            ['role' => $role, 'form' => $form, 'is_new' => $isNew, 'permission_groups' => $this->permissionGroups()],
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
     * Every permission, by resource, for the role screens.
     *
     * @return list<array{resource: ?ResourceDefinition, label: ?string, permissions: list<array{permission: string, name: string, action: ?string, label?: string, domain?: string}>}>
     */
    private function permissionGroups(): array
    {
        $groups = [];
        foreach ($this->registry->names() as $name) {
            $definition = $this->registry->get($name);
            $permissions = [];
            foreach ($definition->getActions() as $action) {
                $permission = ResourceVoter::permission($definition, $action);
                $permissions[] = ['permission' => $permission, 'name' => self::choiceName($permission), 'action' => $action->value];
            }
            $groups[] = ['resource' => $definition, 'label' => null, 'permissions' => $permissions];
        }
        // #[AsPermission] of the application, by their group
        $custom = [];
        foreach ($this->permissions->all() as $permission => $declaration) {
            $custom[$declaration['group']][] = [
                'permission' => $permission,
                'name' => self::choiceName($permission),
                'action' => null,
                'label' => $declaration['label'] ?? $permission,
                'domain' => $declaration['translationDomain'],
            ];
        }
        foreach ($custom as $group => $permissions) {
            $groups[] = ['resource' => null, 'label' => $group, 'permissions' => $permissions];
        }
        $manage = ['permission' => SecurityModel::MANAGE, 'name' => self::choiceName(SecurityModel::MANAGE), 'action' => 'manage'];
        $groups[] = ['resource' => null, 'label' => null, 'permissions' => [$manage]];

        return $groups;
    }

    /**
     * Options of the permission checkboxes. Who manages security is a super admin choice only.
     *
     * @return array<string, mixed>
     */
    private function permissionOptions(): array
    {
        $choices = [];
        foreach ($this->permissionGroups() as $group) {
            foreach ($group['permissions'] as $permission) {
                $choices[$permission['permission']] = $permission['permission'];
            }
        }
        $superAdmin = $this->isGranted(SecurityModel::SUPER_ADMIN);

        return [
            'label' => 'core.security.permissions',
            'choices' => $choices,
            'multiple' => true,
            'expanded' => true,
            'required' => false,
            'mapped' => false,
            'choice_name' => self::choiceName(...),
            'choice_attr' => static fn (string $permission): array => SecurityModel::MANAGE === $permission && !$superAdmin ? ['disabled' => 'disabled'] : [],
        ];
    }

    private static function choiceName(mixed $permission): string
    {
        return str_replace('.', '_', \is_string($permission) ? $permission : '');
    }

    /**
     * @return list<string>
     */
    private static function selected(mixed $data): array
    {
        return \is_array($data) ? array_values(array_filter($data, \is_string(...))) : [];
    }

    private function noStore(Response $response): Response
    {
        $response->setPrivate();
        $response->headers->addCacheControlDirective('no-store');

        return $response;
    }
}

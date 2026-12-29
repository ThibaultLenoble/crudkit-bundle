<?php

declare(strict_types=1);

namespace CrudKit\Bundle\Controller\Api;

use CrudKit\Bundle\Access\SecurityChangeException;
use CrudKit\Bundle\Access\SecurityManager;
use CrudKit\Bundle\Access\SecurityModel;
use CrudKit\Bundle\Access\UserList;
use CrudKit\Bundle\Api\ApiNormalizer;
use CrudKit\Bundle\Entity\Access\Role;
use CrudKit\Bundle\Entity\User\AbstractUser;
use CrudKit\Bundle\Form\Access\RoleType;
use CrudKit\Bundle\Resource\ListQuery;
use CrudKit\Bundle\User\InvalidUserException;
use CrudKit\Bundle\User\UserInvitation;
use CrudKit\Bundle\User\UserManager;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Form\FormFactoryInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Roles, permissions and users through the API (crud_kit.api.admin): the security screens of the
 * back-office, for the same "core.security.manage" and with the same safeguards (SecurityManager).
 */
#[Route('/security', name: 'core_api_security_', defaults: ['_core_api' => '', '_format' => 'json'])]
final class ApiSecurityController extends AbstractApiController
{
    /**
     * @param class-string<AbstractUser> $userClass
     */
    public function __construct(
        private readonly SecurityManager $manager,
        private readonly EntityManagerInterface $entityManager,
        private readonly UserList $userList,
        private readonly ApiNormalizer $normalizer,
        private readonly FormFactoryInterface $formFactory,
        private readonly UserManager $users,
        private readonly UserInvitation $invitation,
        private readonly TokenStorageInterface $tokenStorage,
        private readonly TranslatorInterface $translator,
        #[Autowire(param: 'crud_kit.user_class')]
        private readonly string $userClass,
    ) {
    }

    #[Route('/permissions', name: 'permissions', methods: ['GET'])]
    public function permissions(): JsonResponse
    {
        $this->authorize();
        $items = [];
        foreach ($this->manager->matrix() as $permission => $roles) {
            $items[] = ['permission' => $permission, 'roles' => $roles];
        }

        return $this->json(['items' => $items]);
    }

    /**
     * Roles of the database, then those of the configuration (no id: only their permissions change).
     */
    #[Route('/roles', name: 'roles', methods: ['GET'])]
    public function roles(): JsonResponse
    {
        $this->authorize();
        $matrix = $this->manager->matrix();
        $roles = $this->entityManager->getRepository(Role::class)->findBy([], ['code' => 'ASC']);
        $codes = array_map(static fn (Role $role): string => $role->getCode(), $roles);

        return $this->json(['items' => [
            ...array_map(static fn (Role $role): array => self::roleData($role, $matrix), $roles),
            ...array_map(static fn (string $code): array => self::configRoleData($code, $matrix), array_values(array_diff($this->manager->assignableRoles(), $codes))),
        ]]);
    }

    /**
     * {code, label, parents?, permissions?}.
     */
    #[Route('/roles', name: 'role_new', methods: ['POST'])]
    public function newRole(Request $request): JsonResponse
    {
        $this->authorize();

        return $this->saveRole(new Role(), self::payload($request), true);
    }

    #[Route('/roles/{id}', name: 'role', requirements: ['id' => Requirement::UUID], methods: ['GET'])]
    public function role(string $id): JsonResponse
    {
        $this->authorize();

        return $this->json(self::roleData($this->findRole($id), $this->manager->matrix()));
    }

    /**
     * {label?, parents?, permissions?}: users hold the code, which never changes.
     */
    #[Route('/roles/{id}', name: 'role_edit', requirements: ['id' => Requirement::UUID], methods: ['PATCH'])]
    public function editRole(Request $request, string $id): JsonResponse
    {
        $this->authorize();
        $data = self::payload($request);
        if (\array_key_exists('code', $data)) {
            return self::violation('code', 'The code of a role never changes.');
        }

        return $this->saveRole($this->findRole($id), $data, false);
    }

    #[Route('/roles/{id}', name: 'role_delete', requirements: ['id' => Requirement::UUID], methods: ['DELETE'])]
    public function deleteRole(string $id): Response
    {
        $this->authorize();
        $role = $this->findRole($id);
        try {
            $this->manager->deleteRole($role, $this->token());
        } catch (SecurityChangeException $exception) {
            return $this->refusal($exception);
        }

        return new Response(status: Response::HTTP_NO_CONTENT);
    }

    /**
     * {permissions} of a role of the configuration.
     */
    #[Route('/roles/{code}', name: 'role_config', requirements: ['code' => 'ROLE_[A-Z0-9_]{1,50}'], methods: ['PATCH'])]
    public function configRole(Request $request, string $code): JsonResponse
    {
        $this->authorize();
        if (!\in_array($code, $this->manager->assignableRoles(), true) || $this->manager->isDatabaseRole($code)) {
            throw $this->createNotFoundException();
        }
        $data = self::payload($request);
        if (($unexpected = self::unexpected($data, 'permissions')) instanceof JsonResponse) {
            return $unexpected;
        }

        try {
            $this->manager->saveRolePermissions($code, self::texts($data, 'permissions') ?? throw new BadRequestHttpException('"permissions" is missing.'), $this->token());
        } catch (SecurityChangeException $exception) {
            return $this->refusal($exception, 'permissions');
        }

        return $this->json(self::configRoleData($code, $this->manager->matrix()));
    }

    /**
     * Same page, sort and search parameters as the list of a resource.
     */
    #[Route('/users', name: 'users', methods: ['GET'])]
    public function users(Request $request): JsonResponse
    {
        $this->authorize();

        return $this->json($this->normalizer->page($this->userList->page(ListQuery::fromRequest($request))));
    }

    /**
     * {email, roles?}: the person chooses the password from the e-mail.
     */
    #[Route('/users', name: 'user_invite', methods: ['POST'])]
    public function invite(Request $request): JsonResponse
    {
        $this->authorize();
        if (!$this->invitation->isEnabled()) {
            throw $this->createNotFoundException('Invitations need crud_kit.password_reset.');
        }
        $data = self::payload($request);
        if (($unexpected = self::unexpected($data, 'email', 'roles')) instanceof JsonResponse) {
            return $unexpected;
        }

        try {
            $user = $this->users->prepare(self::text($data, 'email'));
            $this->manager->addUser($user, self::texts($data, 'roles') ?? [], $this->token());
        } catch (InvalidUserException $exception) {
            return self::invalidUser($exception, 'email');
        } catch (SecurityChangeException $exception) {
            return $this->refusal($exception, 'roles');
        }
        $this->invitation->send($user);

        return $this->json(self::userData($user), Response::HTTP_CREATED);
    }

    #[Route('/users/{id}', name: 'user', requirements: ['id' => Requirement::UUID], methods: ['GET'])]
    public function showUser(string $id): JsonResponse
    {
        $this->authorize();

        return $this->json(self::userData($this->findUser($id)));
    }

    /**
     * {roles?, enabled?}.
     */
    #[Route('/users/{id}', name: 'user_edit', requirements: ['id' => Requirement::UUID], methods: ['PATCH'])]
    public function editUser(Request $request, string $id): JsonResponse
    {
        $this->authorize();
        $user = $this->findUser($id);
        $data = self::payload($request);
        if (($unexpected = self::unexpected($data, 'roles', 'enabled')) instanceof JsonResponse) {
            return $unexpected;
        }
        $enabled = $data['enabled'] ?? $user->isEnabled();
        if (!\is_bool($enabled)) {
            throw new BadRequestHttpException('"enabled" must be a boolean.');
        }

        try {
            $this->manager->saveUser($user, self::texts($data, 'roles') ?? $user->getRoles(), $enabled, $this->token());
        } catch (SecurityChangeException $exception) {
            return $this->refusal($exception, 'roles');
        }

        return $this->json(self::userData($user));
    }

    private function authorize(): void
    {
        $this->guard();
        $this->denyAccessUnlessGranted(SecurityModel::MANAGE);
    }

    /**
     * @param array<mixed> $data
     */
    private function saveRole(Role $role, array $data, bool $isNew): JsonResponse
    {
        $permissions = self::texts($data, 'permissions');
        // Checked first: the role and its permissions are saved one after the other
        if (null !== $permissions && [] !== array_diff($permissions, array_keys($this->manager->matrix()))) {
            return $this->refusal(new SecurityChangeException('core.security.invalid'), 'permissions');
        }
        unset($data['permissions']);

        $form = $this->formFactory->createNamed('', RoleType::class, $role, [
            'is_new' => $isNew,
            'roles' => $this->manager->assignableRoles($this->token()),
            'csrf_protection' => false,
        ]);
        $form->submit($data, $isNew);
        if (!$form->isValid()) {
            return self::violations($form);
        }

        try {
            $this->manager->saveRole($role, $this->token());
            if (null !== $permissions) {
                $this->manager->saveRolePermissions($role->getCode(), $permissions, $this->token());
            }
        } catch (SecurityChangeException $exception) {
            return $this->refusal($exception);
        }

        return $this->json(self::roleData($role, $this->manager->matrix()), $isNew ? Response::HTTP_CREATED : Response::HTTP_OK);
    }

    /**
     * @param array<string, list<string>> $matrix
     *
     * @return array<string, mixed>
     */
    private static function roleData(Role $role, array $matrix): array
    {
        return [
            'id' => $role->getId()->toRfc4122(),
            'code' => $role->getCode(),
            'label' => $role->getLabel(),
            'parents' => $role->getParents(),
            'permissions' => self::permissionsOf($role->getCode(), $matrix),
        ];
    }

    /**
     * @param array<string, list<string>> $matrix
     *
     * @return array<string, mixed>
     */
    private static function configRoleData(string $code, array $matrix): array
    {
        return ['id' => null, 'code' => $code, 'label' => null, 'parents' => null, 'permissions' => self::permissionsOf($code, $matrix)];
    }

    /**
     * @param array<string, list<string>> $matrix
     *
     * @return list<string>
     */
    private static function permissionsOf(string $code, array $matrix): array
    {
        return array_keys(array_filter($matrix, static fn (array $roles): bool => \in_array($code, $roles, true)));
    }

    /**
     * @return array<string, mixed>
     */
    private static function userData(AbstractUser $user): array
    {
        return [
            'id' => $user->getId()->toRfc4122(),
            'email' => $user->getEmail(),
            'roles' => $user->getRoles(),
            'enabled' => $user->isEnabled(),
            'locale' => $user->getLocale(),
            'two_factor' => $user->isTotpAuthenticationEnabled(),
            'created_at' => $user->getCreatedAt()->format(\DATE_ATOM),
        ];
    }

    private function refusal(SecurityChangeException $exception, string $field = ''): JsonResponse
    {
        return self::violation($field, $this->translator->trans($exception->getMessage(), [], 'CrudKit'));
    }

    private function findRole(string $id): Role
    {
        return $this->entityManager->find(Role::class, $id) ?? throw $this->createNotFoundException();
    }

    private function findUser(string $id): AbstractUser
    {
        return $this->entityManager->find($this->userClass, $id) ?? throw $this->createNotFoundException();
    }

    private function token(): TokenInterface
    {
        return $this->tokenStorage->getToken() ?? throw $this->createAccessDeniedException();
    }
}

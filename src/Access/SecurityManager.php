<?php

declare(strict_types=1);

namespace CrudKit\Bundle\Access;

use CrudKit\Bundle\Entity\Access\Permission;
use CrudKit\Bundle\Entity\Access\Role;
use CrudKit\Bundle\Entity\User\AbstractUser;
use CrudKit\Bundle\Resource\ResourceDefinition;
use CrudKit\Bundle\Resource\ResourceRegistry;
use CrudKit\Bundle\Security\Resource\ResourceVoter;
use Doctrine\ORM\AbstractQuery;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\AccessDecisionManagerInterface;

/**
 * Every change of roles, permissions and user roles goes through here, with its safeguards:
 * - only a super admin grants ROLE_SUPER_ADMIN, changes who manages security, or edits a super admin;
 * - a role cannot inherit from itself, even through others;
 * - at least one enabled user can still manage security after the change (checked against the
 *   database inside the transaction, rolled back otherwise).
 */
final class SecurityManager
{
    /**
     * @param class-string<AbstractUser> $userClass
     */
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly SecurityModel $model,
        private readonly RoleHierarchy $hierarchy,
        private readonly ResourceRegistry $registry,
        private readonly AccessDecisionManagerInterface $accessDecisionManager,
        private readonly PermissionRegistry $permissions,
        #[Autowire(param: 'crud_kit.user_class')]
        private readonly string $userClass,
    ) {
    }

    /**
     * Every permission: each resource action, then the management of security.
     *
     * @return array<string, list<string>> permission => roles granted now (back-office or code)
     */
    public function matrix(): array
    {
        $matrix = [];
        foreach ($this->registry->names() as $name) {
            $definition = $this->registry->get($name);
            foreach ($definition->getActions() as $action) {
                $permission = ResourceVoter::permission($definition, $action);
                $matrix[$permission] = $this->model->rolesFor($permission) ?? [$definition->getRole($action)];
            }
        }
        foreach ($this->permissions->all() as $permission => $declaration) {
            $matrix[$permission] = $this->model->rolesFor($permission) ?? $declaration['roles'];
        }
        $matrix[SecurityModel::MANAGE] = $this->model->rolesFor(SecurityModel::MANAGE) ?? [];

        return $matrix;
    }

    /**
     * Roles that can be granted or assigned (ROLE_SUPER_ADMIN apart: it always has everything).
     *
     * @return list<string>
     */
    public function assignableRoles(): array
    {
        $roles = array_values(array_filter($this->hierarchy->knownRoles(), static fn (string $role): bool => SecurityModel::SUPER_ADMIN !== $role));
        sort($roles);

        return $roles;
    }

    /**
     * Whether the role is stored in the database (created in the back-office), from the cached model.
     */
    public function isDatabaseRole(string $code): bool
    {
        return isset($this->model->roles()[$code]);
    }

    /**
     * The list of the accounts, for the back-office and the API.
     */
    public function usersList(): ResourceDefinition
    {
        return ResourceDefinition::create('user', $this->userClass)
            ->listField('email', sortable: true)
            ->listField('roles')
            ->listField('enabled', sortable: true)
            ->search('email')
            ->sortBy('email');
    }

    public function saveRole(Role $role): void
    {
        if (\in_array($role->getCode(), Role::RESERVED, true)) {
            throw new SecurityChangeException('core.security.role.code_reserved');
        }
        if ([] !== array_diff($role->getParents(), $this->assignableRoles())) {
            throw new SecurityChangeException('core.security.invalid');
        }
        if ($this->inheritsFrom($role)) {
            throw new SecurityChangeException('core.security.role.cycle');
        }

        $this->commit(function () use ($role): void {
            $this->entityManager->persist($role);
        });
    }

    public function deleteRole(Role $role): void
    {
        $this->commit(function () use ($role): void {
            $code = $role->getCode();

            // No dangling grant that a new role of the same code would silently get back
            foreach ($this->entityManager->getRepository(Permission::class)->findAll() as $permission) {
                $permission->setRoles(array_values(array_diff($permission->getRoles(), [$code])));
            }
            foreach ($this->usersWithRole($code) as $user) {
                $user->setRoles(array_values(array_diff($user->getRoles(), [$code, 'ROLE_USER'])));
            }
            $this->entityManager->remove($role);
        });
    }

    /**
     * Permissions granted to the role itself (not through the roles it includes).
     *
     * @return list<string>
     */
    public function permissionsOf(string $code): array
    {
        return array_keys(array_filter($this->matrix(), static fn (array $roles): bool => \in_array($code, $roles, true)));
    }

    /**
     * Grants exactly these permissions to the role, and leaves the other roles as they are.
     * Only a super admin changes who manages security: for anyone else that permission is kept.
     *
     * @param list<string> $permissions
     */
    public function saveRolePermissions(string $code, array $permissions, TokenInterface $actor): void
    {
        $matrix = $this->matrix();
        if (!\in_array($code, $this->assignableRoles(), true) || [] !== array_diff($permissions, array_keys($matrix))) {
            throw new SecurityChangeException('core.security.invalid');
        }

        $superAdmin = $this->isSuperAdmin($actor);
        $changes = [];
        foreach ($matrix as $permission => $roles) {
            $has = \in_array($code, $roles, true);
            $wanted = SecurityModel::MANAGE === $permission && !$superAdmin ? $has : \in_array($permission, $permissions, true);
            if ($has !== $wanted) {
                $roles = $wanted ? [...$roles, $code] : array_values(array_diff($roles, [$code]));
                sort($roles);
                $changes[$permission] = $roles;
            }
        }
        if ([] === $changes) {
            return;
        }

        $this->commit(function () use ($changes): void {
            $repository = $this->entityManager->getRepository(Permission::class);
            foreach ($changes as $permission => $roles) {
                $row = $repository->findOneBy(['attribute' => $permission]) ?? new Permission($permission);
                $this->entityManager->persist($row->setRoles($roles));
            }
        });
    }

    /**
     * @param list<string> $roles
     */
    public function saveUser(AbstractUser $user, array $roles, bool $enabled, TokenInterface $actor): void
    {
        $roles = $this->assertAssignable($user, $roles, $actor);

        $this->commit(static function () use ($user, $roles, $enabled): void {
            // Roles are part of the session check: the user is logged out on the next request
            $user->setRoles($roles)->setEnabled($enabled);
        });
    }

    /**
     * Saves a new user (an invitation) with its roles, under the same rules as saveUser().
     *
     * @param list<string> $roles
     *
     * @throws SecurityChangeException
     */
    public function addUser(AbstractUser $user, array $roles, TokenInterface $actor): void
    {
        $roles = $this->assertAssignable($user, $roles, $actor);

        $this->commit(function () use ($user, $roles): void {
            $user->setRoles($roles);
            $this->entityManager->persist($user);
        });
    }

    /**
     * Roles the actor may give the user: known ones, ROLE_SUPER_ADMIN by a super admin only.
     *
     * @param list<string> $roles
     *
     * @return list<string>
     *
     * @throws SecurityChangeException
     */
    private function assertAssignable(AbstractUser $user, array $roles, TokenInterface $actor): array
    {
        $roles = array_values(array_unique(array_diff($roles, ['ROLE_USER'])));
        $allowed = [...$this->assignableRoles(), SecurityModel::SUPER_ADMIN];
        if ([] !== array_diff($roles, $allowed)) {
            throw new SecurityChangeException('core.security.invalid');
        }

        $wasSuperAdmin = \in_array(SecurityModel::SUPER_ADMIN, $user->getRoles(), true);
        $becomesSuperAdmin = \in_array(SecurityModel::SUPER_ADMIN, $roles, true);
        if (($wasSuperAdmin || $becomesSuperAdmin) && !$this->isSuperAdmin($actor)) {
            throw new SecurityChangeException('core.security.super_admin_only');
        }

        return $roles;
    }

    /**
     * Applies the change in a transaction, checks the result against the database, then commits
     * or rolls back. Not wrapInTransaction(): it closes the entity manager on a refusal.
     *
     * @param callable(): void $change
     */
    private function commit(callable $change): void
    {
        $connection = $this->entityManager->getConnection();
        $connection->beginTransaction();
        try {
            $change();
            $this->entityManager->flush();

            $this->model->reloadFromDatabase();
            if (!$this->someoneCanManage()) {
                throw new SecurityChangeException('core.security.last_manager');
            }
            $connection->commit();
        } catch (\Throwable $exception) {
            $connection->rollBack();
            $this->model->reset();

            throw $exception;
        }
        $this->model->invalidate();
    }

    private function someoneCanManage(): bool
    {
        $rows = $this->entityManager->createQueryBuilder()
            ->select('u.roles AS roles')
            ->from($this->userClass, 'u')
            ->where('u.enabled = true')
            ->getQuery()
            ->toIterable();

        foreach ($rows as $row) {
            $roles = \is_array($row) && \is_array($row['roles'] ?? null) ? array_filter($row['roles'], \is_string(...)) : [];
            if (array_any($roles, $this->managesSecurity(...))) {
                return true;
            }
        }

        return false;
    }

    /**
     * Whether the user may manage security, as a super admin or through a role.
     */
    public function isManager(AbstractUser $user): bool
    {
        return array_any($user->getRoles(), $this->managesSecurity(...));
    }

    /**
     * Whether holding this role opens the management of security.
     */
    private function managesSecurity(string $role): bool
    {
        $reached = $this->hierarchy->getReachableRoleNames([$role]);

        return \in_array(SecurityModel::SUPER_ADMIN, $reached, true)
            || [] !== array_intersect($reached, $this->model->rolesFor(SecurityModel::MANAGE) ?? []);
    }

    private function isSuperAdmin(TokenInterface $actor): bool
    {
        return $this->accessDecisionManager->decide($actor, [SecurityModel::SUPER_ADMIN]);
    }

    /**
     * Whether the role would include itself through the roles it includes.
     */
    private function inheritsFrom(Role $role): bool
    {
        $parents = [...$this->model->parents(), $role->getCode() => $role->getParents()];
        $seen = [];
        $queue = $role->getParents();
        while ([] !== $queue) {
            $code = array_shift($queue);
            if ($code === $role->getCode()) {
                return true;
            }
            if (!isset($seen[$code])) {
                $seen[$code] = true;
                array_push($queue, ...$parents[$code] ?? []);
            }
        }

        return false;
    }

    /**
     * Users holding the role. The roles of every user are read as plain arrays, one row at a time,
     * and only the users concerned are loaded: deleting a role stays cheap with many accounts.
     *
     * @return list<AbstractUser>
     */
    private function usersWithRole(string $code): array
    {
        $ids = [];
        $rows = $this->entityManager->createQuery('SELECT u.id, u.roles FROM ' . $this->userClass . ' u')->toIterable([], AbstractQuery::HYDRATE_ARRAY);
        foreach ($rows as $row) {
            if (\is_array($row) && isset($row['id']) && \is_array($row['roles'] ?? null) && \in_array($code, $row['roles'], true)) {
                $ids[] = $row['id'];
            }
        }
        if ([] === $ids) {
            return [];
        }

        return array_values(array_filter(
            $this->entityManager->getRepository($this->userClass)->findBy(['id' => $ids]),
            static fn (object $user): bool => $user instanceof AbstractUser,
        ));
    }
}

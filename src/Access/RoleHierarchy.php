<?php

declare(strict_types=1);

namespace CrudKit\Bundle\Access;

use CrudKit\Bundle\Resource\ResourceRegistry;
use Symfony\Component\DependencyInjection\Attribute\AsDecorator;
use Symfony\Component\DependencyInjection\Attribute\AutowireDecorated;
use Symfony\Component\Security\Core\Role\RoleHierarchyInterface;
use Symfony\Contracts\Service\ResetInterface;

/**
 * Hierarchy of the configuration (security.role_hierarchy) plus the one set in the
 * back-office. ROLE_SUPER_ADMIN reaches every known role.
 */
#[AsDecorator('security.role_hierarchy')]
final class RoleHierarchy implements RoleHierarchyInterface, ResetInterface
{
    /** @var list<string>|null */
    private ?array $codeRoles = null;

    /**
     * Reachable roles by set of roles, for the version of the model they were computed with: the
     * voters ask for the same token many times a page.
     *
     * @var array<string, list<string>>
     */
    private array $reachable = [];

    private int $version = -1;

    /**
     * @param list<string> $staticRoles roles of the configured hierarchy, set by RoleHierarchyPass
     */
    public function __construct(
        #[AutowireDecorated]
        private readonly RoleHierarchyInterface $inner,
        private readonly SecurityModel $model,
        private readonly ResourceRegistry $registry,
        private readonly array $staticRoles = [],
    ) {
    }

    public function getReachableRoleNames(array $roles): array
    {
        if ($this->version !== $this->model->version()) {
            $this->version = $this->model->version();
            $this->reachable = [];
        }
        $key = implode(',', $roles);

        return $this->reachable[$key] ??= $this->reach($roles);
    }

    /**
     * @param array<string> $roles
     *
     * @return list<string>
     */
    private function reach(array $roles): array
    {
        $reached = [];
        $queue = $roles;
        while ([] !== $queue) {
            $new = [];
            foreach ($this->inner->getReachableRoleNames($queue) as $role) {
                if (!isset($reached[$role])) {
                    $reached[$role] = true;
                    array_push($new, ...$this->model->parents()[$role] ?? []);
                }
            }
            $queue = array_values(array_filter($new, static fn (string $role): bool => !isset($reached[$role])));
        }

        if (isset($reached[SecurityModel::SUPER_ADMIN])) {
            foreach ($this->knownRoles() as $role) {
                $reached[$role] = true;
            }
        }

        return array_keys($reached);
    }

    public function reset(): void
    {
        $this->reachable = [];
    }

    /**
     * Every role the application knows: configured, used by a resource, or set in the back-office.
     *
     * @return list<string>
     */
    public function knownRoles(): array
    {
        if (null === $this->codeRoles) {
            $roles = $this->staticRoles;
            foreach ($this->registry->names() as $name) {
                $definition = $this->registry->get($name);
                foreach ($definition->getActions() as $action) {
                    $roles[] = $definition->getRole($action);
                }
            }
            $this->codeRoles = array_values(array_unique($roles));
        }

        return array_values(array_unique([...$this->codeRoles, ...array_keys($this->model->roles())]));
    }
}

<?php

declare(strict_types=1);

namespace Tlenoble\CoreBundle\Access;

use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\DependencyInjection\Attribute\Target;
use Symfony\Contracts\Cache\CacheInterface;
use Symfony\Contracts\Service\ResetInterface;
use Tlenoble\CoreBundle\Entity\Access\Permission;
use Tlenoble\CoreBundle\Entity\Access\Role;

/**
 * Roles and permissions set from the back-office, read on every request: kept in the cache
 * (no SQL per page) and dropped from it whenever they change.
 *
 * @phpstan-type Snapshot array{roles: array<string, string>, parents: array<string, list<string>>, permissions: array<string, list<string>>}
 */
final class SecurityModel implements ResetInterface
{
    public const string SUPER_ADMIN = 'ROLE_SUPER_ADMIN';
    public const string MANAGE = 'core.security.manage';
    public const string CACHE_POOL = 'tlenoble_core.security_cache';
    private const string CACHE_KEY = 'model';

    /** @var Snapshot|null */
    private ?array $snapshot = null;

    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        #[Target(self::CACHE_POOL)]
        private readonly CacheInterface $cache,
    ) {
    }

    /**
     * @return array<string, string> code => label
     */
    public function roles(): array
    {
        return $this->snapshot()['roles'];
    }

    /**
     * @return array<string, list<string>> code => inherited codes
     */
    public function parents(): array
    {
        return $this->snapshot()['parents'];
    }

    /**
     * Roles granted a permission, or null when the back-office never set it (the code decides).
     *
     * @return list<string>|null
     */
    public function rolesFor(string $attribute): ?array
    {
        return $this->snapshot()['permissions'][$attribute] ?? null;
    }

    public function invalidate(): void
    {
        $this->snapshot = null;
        $this->cache->delete(self::CACHE_KEY);
    }

    /**
     * Reads the database again, without the cache: for the checks made before a commit.
     */
    public function reloadFromDatabase(): void
    {
        $this->snapshot = $this->load();
    }

    public function reset(): void
    {
        $this->snapshot = null;
    }

    /**
     * @return Snapshot
     */
    private function snapshot(): array
    {
        return $this->snapshot ??= $this->cache->get(self::CACHE_KEY, $this->load(...));
    }

    /**
     * @return Snapshot
     */
    private function load(): array
    {
        $roles = [];
        $parents = [];
        foreach ($this->entityManager->getRepository(Role::class)->findAll() as $role) {
            $roles[$role->getCode()] = $role->getLabel();
            $parents[$role->getCode()] = $role->getParents();
        }

        $permissions = [];
        foreach ($this->entityManager->getRepository(Permission::class)->findAll() as $permission) {
            $permissions[$permission->getAttribute()] = $permission->getRoles();
        }

        return ['roles' => $roles, 'parents' => $parents, 'permissions' => $permissions];
    }
}

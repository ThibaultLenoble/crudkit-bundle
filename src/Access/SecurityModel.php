<?php

declare(strict_types=1);

namespace CrudKit\Bundle\Access;

use CrudKit\Bundle\Entity\Access\Permission;
use CrudKit\Bundle\Entity\Access\Role;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\DependencyInjection\Attribute\Target;
use Symfony\Contracts\Cache\CacheInterface;
use Symfony\Contracts\Cache\ItemInterface;
use Symfony\Contracts\Service\ResetInterface;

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
    public const string CACHE_POOL = 'crud_kit.security_cache';
    private const string CACHE_KEY = 'model';
    /** A right taken away is refused everywhere within this delay, in seconds */
    private const int LIFETIME = 60;

    /** @var Snapshot|null */
    private ?array $snapshot = null;

    /** Changes with the data, for what is computed from it (RoleHierarchy) */
    private int $version = 0;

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

    /**
     * Number that changes whenever the roles or permissions may have changed.
     */
    public function version(): int
    {
        return $this->version;
    }

    public function invalidate(): void
    {
        ++$this->version;
        $this->snapshot = null;
        $this->cache->delete(self::CACHE_KEY);
    }

    /**
     * Reads the database again, without the cache: for the checks made before a commit.
     */
    public function reloadFromDatabase(): void
    {
        ++$this->version;
        $this->snapshot = $this->load();
    }

    public function reset(): void
    {
        ++$this->version;
        $this->snapshot = null;
    }

    /**
     * @return Snapshot
     */
    private function snapshot(): array
    {
        return $this->snapshot ??= $this->cache->get(self::CACHE_KEY, function (ItemInterface $item): array {
            // Another server may have changed them, with a cache of its own
            $item->expiresAfter(self::LIFETIME);

            return $this->load();
        });
    }

    /**
     * @return Snapshot
     */
    private function load(): array
    {
        // Plain arrays: the snapshot goes to the cache, the entities need not be tracked
        $roles = [];
        $parents = [];
        /** @var list<array{code: string, label: string, parents: mixed}> $rows */
        $rows = $this->entityManager->createQuery('SELECT r.code, r.label, r.parents FROM ' . Role::class . ' r')->getArrayResult();
        foreach ($rows as $row) {
            $roles[$row['code']] = $row['label'];
            $parents[$row['code']] = self::strings($row['parents']);
        }

        $permissions = [];
        /** @var list<array{attribute: string, roles: mixed}> $rows */
        $rows = $this->entityManager->createQuery('SELECT p.attribute, p.roles FROM ' . Permission::class . ' p')->getArrayResult();
        foreach ($rows as $row) {
            $permissions[$row['attribute']] = self::strings($row['roles']);
        }

        return ['roles' => $roles, 'parents' => $parents, 'permissions' => $permissions];
    }

    /**
     * @return list<string>
     */
    private static function strings(mixed $values): array
    {
        return \is_array($values) ? array_values(array_filter($values, \is_string(...))) : [];
    }
}

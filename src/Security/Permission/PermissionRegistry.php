<?php

declare(strict_types=1);

namespace Tlenoble\CoreBundle\Security\Permission;

/**
 * Permissions declared with #[AsPermission], compiled by PermissionPass.
 */
final readonly class PermissionRegistry
{
    /**
     * @param array<string, array{label: ?string, group: string, roles: list<string>, translationDomain: string}> $permissions
     */
    public function __construct(
        private array $permissions = [],
    ) {
    }

    public function has(string $name): bool
    {
        return isset($this->permissions[$name]);
    }

    /**
     * @return array<string, array{label: ?string, group: string, roles: list<string>, translationDomain: string}>
     */
    public function all(): array
    {
        return $this->permissions;
    }

    /**
     * @return list<string> roles that hold it until the back-office says otherwise
     */
    public function defaultRoles(string $name): array
    {
        return $this->permissions[$name]['roles'] ?? [];
    }
}

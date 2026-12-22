<?php

declare(strict_types=1);

namespace Tlenoble\CoreBundle\Security\Voter;

use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\AccessDecisionManagerInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Vote;
use Symfony\Component\Security\Core\Authorization\Voter\Voter;
use Tlenoble\CoreBundle\Security\Permission\PermissionRegistry;
use Tlenoble\CoreBundle\Security\Permission\SecurityModel;

/**
 * Grants a #[AsPermission] permission to ROLE_SUPER_ADMIN and to the roles given in the
 * back-office (or its default roles while none are). Nobody else.
 *
 * @extends Voter<string, mixed>
 */
final class PermissionVoter extends Voter
{
    public function __construct(
        private readonly AccessDecisionManagerInterface $accessDecisionManager,
        private readonly SecurityModel $model,
        private readonly PermissionRegistry $permissions,
    ) {
    }

    protected function supports(string $attribute, mixed $subject): bool
    {
        return $this->permissions->has($attribute);
    }

    protected function voteOnAttribute(string $attribute, mixed $subject, TokenInterface $token, ?Vote $vote = null): bool
    {
        $roles = [SecurityModel::SUPER_ADMIN, ...$this->model->rolesFor($attribute) ?? $this->permissions->defaultRoles($attribute)];

        return array_any($roles, fn (string $role): bool => $this->accessDecisionManager->decide($token, [$role]));
    }
}

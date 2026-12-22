<?php

declare(strict_types=1);

namespace Tlenoble\CoreBundle\Security\Voter;

use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\AccessDecisionManagerInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Vote;
use Symfony\Component\Security\Core\Authorization\Voter\Voter;
use Tlenoble\CoreBundle\Security\Permission\SecurityModel;

/**
 * "core.security.manage": the screens of roles, permissions and users. ROLE_SUPER_ADMIN always,
 * plus the roles a super admin gave it in the back-office. Nobody else.
 *
 * @extends Voter<string, mixed>
 */
final class SecurityManageVoter extends Voter
{
    public function __construct(
        private readonly AccessDecisionManagerInterface $accessDecisionManager,
        private readonly SecurityModel $model,
    ) {
    }

    protected function supports(string $attribute, mixed $subject): bool
    {
        return SecurityModel::MANAGE === $attribute;
    }

    protected function voteOnAttribute(string $attribute, mixed $subject, TokenInterface $token, ?Vote $vote = null): bool
    {
        $roles = [SecurityModel::SUPER_ADMIN, ...$this->model->rolesFor(SecurityModel::MANAGE) ?? []];

        return array_any($roles, fn (string $role): bool => $this->accessDecisionManager->decide($token, [$role]));
    }
}

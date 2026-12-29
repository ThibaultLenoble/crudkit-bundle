<?php

declare(strict_types=1);

namespace CrudKit\Bundle\Security\Resource;

use CrudKit\Bundle\Access\SecurityModel;
use CrudKit\Bundle\Resource\Action;
use CrudKit\Bundle\Resource\ItemOwnership;
use CrudKit\Bundle\Resource\ResourceDefinition;
use CrudKit\Bundle\Resource\ResourceSubject;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\AccessDecisionManagerInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Vote;
use Symfony\Component\Security\Core\Authorization\Voter\Voter;

/**
 * Grants a resource action to users holding one of its roles (role hierarchy included), when
 * the action is enabled. The roles are those set in the back-office for "<resource>.<action>",
 * or the role of the definition when none was set. ROLE_SUPER_ADMIN is always granted, except
 * on the items of someone else when the entity has an #[Owner].
 * Everything else is denied: no rule, no access.
 *
 * Finer rules (state of the item...) go in an application voter on the same
 * attributes, with the "unanimous" strategy or by decorating this voter.
 *
 * @extends Voter<string, ResourceSubject>
 */
final class ResourceVoter extends Voter
{
    public function __construct(
        private readonly AccessDecisionManagerInterface $accessDecisionManager,
        private readonly SecurityModel $model,
        private readonly ItemOwnership $ownership,
    ) {
    }

    protected function supports(string $attribute, mixed $subject): bool
    {
        return $subject instanceof ResourceSubject && str_starts_with($attribute, 'core.resource.');
    }

    protected function voteOnAttribute(string $attribute, mixed $subject, TokenInterface $token, ?Vote $vote = null): bool
    {
        $action = Action::tryFrom(substr($attribute, \strlen('core.resource.')));
        if (null === $action || !$subject->definition->hasAction($action)) {
            return false;
        }

        // An item action without its item (or the reverse) is a programming error: refuse it
        if ($action->needsSubject() !== $subject->hasItem()) {
            return false;
        }

        if (null !== $subject->item && !$subject->item instanceof ($subject->definition->getEntityClass())) {
            return false;
        }

        // #[Owner] comes before every role, the super admin included
        if (null !== $subject->item && !(Action::Show === $action ? $this->ownership->canRead($subject->item, $token) : $this->ownership->canChange($subject->item, $token))) {
            return false;
        }

        if ($this->accessDecisionManager->decide($token, [SecurityModel::SUPER_ADMIN])) {
            return true;
        }

        $roles = $this->model->rolesFor(self::permission($subject->definition, $action)) ?? [$subject->definition->getRole($action)];

        // Any of the roles: one decision per role, the affirmative strategy is not assumed
        return array_any($roles, fn (string $role): bool => $this->accessDecisionManager->decide($token, [$role]));
    }

    /**
     * Name of the permission set in the back-office for an action: "product.edit".
     */
    public static function permission(ResourceDefinition $definition, Action $action): string
    {
        return $definition->getName() . '.' . $action->value;
    }
}

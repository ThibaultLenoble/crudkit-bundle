<?php

declare(strict_types=1);

namespace Tlenoble\CoreBundle\Security\Voter;

use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\AccessDecisionManagerInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Vote;
use Symfony\Component\Security\Core\Authorization\Voter\Voter;
use Tlenoble\CoreBundle\Resource\Action;
use Tlenoble\CoreBundle\Resource\ResourceSubject;

/**
 * Grants a resource action to users holding the role of the definition for that action (role
 * hierarchy included), when the action is enabled. Everything else is denied: no rule, no access.
 *
 * Finer rules (ownership, state of the item...) go in an application voter on the same
 * attributes, with the "unanimous" strategy or by decorating this voter.
 *
 * @extends Voter<string, ResourceSubject>
 */
final class ResourceVoter extends Voter
{
    public function __construct(
        private readonly AccessDecisionManagerInterface $accessDecisionManager,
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
        if ($action->needsSubject() !== (null !== $subject->item)) {
            return false;
        }

        if (null !== $subject->item && !$subject->item instanceof ($subject->definition->getEntityClass())) {
            return false;
        }

        return $this->accessDecisionManager->decide($token, [$subject->definition->getRole($action)]);
    }
}

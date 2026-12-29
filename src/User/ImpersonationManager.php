<?php

declare(strict_types=1);

namespace CrudKit\Bundle\User;

use CrudKit\Bundle\Access\RoleHierarchy;
use CrudKit\Bundle\Access\SecurityManager;
use CrudKit\Bundle\Audit\AuditAction;
use CrudKit\Bundle\Audit\AuditLogger;
use CrudKit\Bundle\Audit\AuditRecord;
use CrudKit\Bundle\Entity\User\AbstractUser;
use Symfony\Component\DependencyInjection\Attribute\Target;
use Symfony\Component\HttpKernel\Exception\TooManyRequestsHttpException;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;
use Symfony\Component\Security\Core\Authentication\Token\SwitchUserToken;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\AccessDecisionManagerInterface;

/**
 * Who may use the account of whom (crud_kit.impersonation), for the back-office and the API. In
 * both, the security token is a SwitchUserToken that keeps the token of the real person.
 */
final class ImpersonationManager
{
    public const string PERMISSION = 'core.user.impersonate';

    public function __construct(
        private readonly AccessDecisionManagerInterface $accessDecisionManager,
        private readonly SecurityManager $securityManager,
        private readonly RoleHierarchy $hierarchy,
        private readonly ImpersonationPolicyInterface $policy,
        private readonly AuditLogger $logger,
        #[Target('crud_kit_impersonation.limiter')]
        private readonly RateLimiterFactoryInterface $limiter,
    ) {
    }

    /**
     * The rules of the core, checked at the start then on each request: the permission, an
     * enabled account of someone else, who does not manage security and has no role that the
     * actor lacks. An impersonation never starts from another one.
     */
    public function isAllowed(TokenInterface $actorToken, AbstractUser $target): bool
    {
        $actor = $actorToken->getUser();
        if (!$actor instanceof AbstractUser || $actorToken instanceof SwitchUserToken) {
            return false;
        }

        return $actor->isEnabled()
            && $target->isEnabled()
            && !$actor->getId()->equals($target->getId())
            && $this->accessDecisionManager->decide($actorToken, [self::PERMISSION])
            && !$this->securityManager->isManager($target)
            && [] === array_diff($this->hierarchy->getReachableRoleNames($target->getRoles()), $this->hierarchy->getReachableRoleNames($actor->getRoles()));
    }

    public function needsCode(): bool
    {
        return $this->policy->needsCode();
    }

    /**
     * Asks the policy (the consent of the user, say), after isAllowed(), and logs the start.
     */
    public function start(AbstractUser $actor, AbstractUser $target, #[\SensitiveParameter] string $code): bool
    {
        if (!$this->limiter->create($actor->getId()->toRfc4122())->consume()->isAccepted()) {
            throw new TooManyRequestsHttpException();
        }
        if (!$this->policy->allows($actor, $target, $code)) {
            return false;
        }
        $this->log(AuditAction::Impersonate, $actor, $target);

        return true;
    }

    public function stop(SwitchUserToken $token): void
    {
        $actor = $token->getOriginalToken()->getUser();
        $target = $token->getUser();
        if ($actor instanceof AbstractUser && $target instanceof AbstractUser) {
            $this->log(AuditAction::ImpersonateEnd, $actor, $target);
        }
    }

    private function log(AuditAction $action, AbstractUser $actor, AbstractUser $target): void
    {
        $this->logger->log(new AuditRecord($action, 'user', $target->getId()->toRfc4122(), $target->getEmail(), actor: $actor->getUserIdentifier()));
    }
}

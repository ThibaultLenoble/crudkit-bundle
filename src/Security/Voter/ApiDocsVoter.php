<?php

declare(strict_types=1);

namespace Tlenoble\CoreBundle\Security\Voter;

use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\AccessDecisionManagerInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Vote;
use Symfony\Component\Security\Core\Authorization\Voter\Voter;
use Tlenoble\CoreBundle\Resource\ResourceRegistry;
use Tlenoble\CoreBundle\Security\Permission\SecurityModel;

/**
 * "core.api.docs": the API documentation page of the back-office. Needs the API role (as any
 * API call does) and at least one resource with an API.
 *
 * @extends Voter<string, mixed>
 */
final class ApiDocsVoter extends Voter
{
    public const string ATTRIBUTE = 'core.api.docs';

    public function __construct(
        private readonly AccessDecisionManagerInterface $accessDecisionManager,
        private readonly ResourceRegistry $registry,
        #[Autowire(param: 'tlenoble_core.api.role')]
        private readonly string $apiRole,
    ) {
    }

    protected function supports(string $attribute, mixed $subject): bool
    {
        return self::ATTRIBUTE === $attribute;
    }

    protected function voteOnAttribute(string $attribute, mixed $subject, TokenInterface $token, ?Vote $vote = null): bool
    {
        if (!array_any($this->registry->names(), fn (string $name): bool => $this->registry->get($name)->hasApi())) {
            return false;
        }

        return $this->accessDecisionManager->decide($token, [SecurityModel::SUPER_ADMIN])
            || $this->accessDecisionManager->decide($token, [$this->apiRole]);
    }
}

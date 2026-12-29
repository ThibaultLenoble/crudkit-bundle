<?php

declare(strict_types=1);

namespace CrudKit\Bundle\Security\Api;

use CrudKit\Bundle\Api\ApiTokenManager;
use CrudKit\Bundle\Entity\User\AbstractUser;
use Symfony\Component\Security\Core\Exception\BadCredentialsException;
use Symfony\Component\Security\Http\AccessToken\AccessTokenHandlerInterface;
use Symfony\Component\Security\Http\Authenticator\Passport\Badge\UserBadge;

/**
 * Firewall handler of the API (`access_token: {token_handler: CrudKit\Bundle\Security\Api\ApiTokenHandler}`).
 */
final class ApiTokenHandler implements AccessTokenHandlerInterface
{
    /** Attribute of the user badge: who uses the account, null for its owner */
    public const string IMPERSONATOR = 'crud_kit_impersonator';

    public function __construct(
        private readonly ApiTokenManager $tokens,
    ) {
    }

    public function getUserBadgeFrom(#[\SensitiveParameter] string $accessToken): UserBadge
    {
        $token = $this->tokens->find($accessToken) ?? throw new BadCredentialsException('Invalid access token.');
        $user = $token->getUser();

        return new UserBadge($user->getUserIdentifier(), static fn (): AbstractUser => $user, [self::IMPERSONATOR => $token->getImpersonator()]);
    }
}

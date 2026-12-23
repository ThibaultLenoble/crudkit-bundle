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
final readonly class ApiTokenHandler implements AccessTokenHandlerInterface
{
    public function __construct(
        private ApiTokenManager $tokens,
    ) {
    }

    public function getUserBadgeFrom(#[\SensitiveParameter] string $accessToken): UserBadge
    {
        $token = $this->tokens->find($accessToken) ?? throw new BadCredentialsException('Invalid access token.');
        $user = $token->getUser();

        return new UserBadge($user->getUserIdentifier(), static fn (): AbstractUser => $user);
    }
}

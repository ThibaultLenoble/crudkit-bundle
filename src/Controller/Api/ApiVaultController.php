<?php

declare(strict_types=1);

namespace CrudKit\Bundle\Controller\Api;

use CrudKit\Bundle\Api\ApiTokenManager;
use CrudKit\Bundle\Entity\User\AbstractUser;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\AccessToken\HeaderAccessTokenExtractor;
use Symfony\Contracts\Service\Attribute\Required;

/**
 * The vault through the API, with the token of a login: a personal token is often left on a server.
 */
#[Route('/account/vault', name: 'core_api_account_vault_', defaults: ['_core_api' => '', '_format' => 'json'])]
final class ApiVaultController extends AbstractVaultController
{
    private ApiTokenManager $tokens;

    #[Required]
    public function setTokens(ApiTokenManager $tokens): void
    {
        $this->tokens = $tokens;
    }

    protected function authorize(Request $request): AbstractUser
    {
        $user = $this->getUser();
        $plain = new HeaderAccessTokenExtractor()->extractAccessToken($request);
        if (!$user instanceof AbstractUser || null === $plain || true !== $this->tokens->find($plain)?->isLogin()) {
            throw $this->createAccessDeniedException('Needs the token of a login.');
        }

        return $user;
    }
}

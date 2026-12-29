<?php

declare(strict_types=1);

namespace CrudKit\Bundle\Controller\User;

use CrudKit\Bundle\Controller\Api\AbstractVaultController;
use CrudKit\Bundle\Entity\User\AbstractUser;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;

/**
 * The vault for the pages of the back-office (vault.js): the session, and a CSRF token in a header.
 */
#[Route('/account/vault', name: 'core_account_vault_', defaults: ['_core_api' => '', '_format' => 'json'])]
final class VaultController extends AbstractVaultController
{
    public const string TOKEN_ID = 'core-vault';

    protected function authorize(Request $request): AbstractUser
    {
        $user = $this->getUser();
        if (!$user instanceof AbstractUser || (!$request->isMethodSafe() && !$this->isCsrfTokenValid(self::TOKEN_ID, $request->headers->get('X-CSRF-Token')))) {
            throw $this->createAccessDeniedException();
        }

        return $user;
    }
}

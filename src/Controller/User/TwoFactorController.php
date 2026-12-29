<?php

declare(strict_types=1);

namespace CrudKit\Bundle\Controller\User;

use CrudKit\Bundle\Api\ApiTokenManager;
use CrudKit\Bundle\Entity\User\AbstractUser;
use CrudKit\Bundle\User\IdentityCheck;
use CrudKit\Bundle\User\TwoFactorManager;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Enrolment and removal of two-factor authentication (TOTP app + 10 backup codes) by the user.
 * The secret is only saved once the user proved their app produces valid codes.
 */
final class TwoFactorController extends AbstractController
{
    private const string SESSION_SECRET = '_crud_kit_pending_totp';

    public function __construct(
        private readonly TwoFactorManager $twoFactor,
        private readonly IdentityCheck $identity,
        private readonly ApiTokenManager $tokens,
    ) {
    }

    public function manage(Request $request): Response
    {
        $user = $this->user();
        $session = $request->getSession();

        if ($user->isTotpAuthenticationEnabled()) {
            return $this->render('@CrudKit/account/two_factor.html.twig', [
                'enabled' => true,
                'backup_codes_left' => $user->countBackupCodes(),
            ]);
        }

        $secret = $session->get(self::SESSION_SECRET);
        if (!\is_string($secret)) {
            $secret = $this->twoFactor->generateSecret();
            $session->set(self::SESSION_SECRET, $secret);
        }

        $error = null;
        if ($request->isMethod('POST')) {
            if (!$this->isCsrfTokenValid('core-2fa-enable', $request->getPayload()->getString('_token'))) {
                throw $this->createAccessDeniedException('Invalid CSRF token.');
            }

            // A code will then open the account on its own: an open session is not enough
            $valid = $this->identity->password($user, $request->getPayload()->getString('password'));
            $codes = true === $valid ? $this->twoFactor->enable($user, $secret, $request->getPayload()->getString('code')) : null;
            if (null !== $codes) {
                $session->remove(self::SESSION_SECRET);
                $this->tokens->revokeLogins($user);

                // Shown once; the session ends with the next request (security setting changed)
                return $this->render('@CrudKit/account/two_factor_codes.html.twig', ['codes' => $codes]);
            }
            $error = match ($valid) {
                true => 'core.two_factor.invalid_code',
                false => 'core.api_error.wrong_password',
                null => 'core.login.error.throttled',
            };
        }

        $uri = $this->twoFactor->provisioningUri($user, $secret);

        return $this->render('@CrudKit/account/two_factor.html.twig', [
            'enabled' => false,
            'secret' => $secret,
            'provisioning_uri' => $uri,
            'qr_code' => TwoFactorManager::qrCode($uri),
            'error' => $error,
        ], null !== $error ? new Response(status: Response::HTTP_UNPROCESSABLE_ENTITY) : null);
    }

    public function disable(Request $request): RedirectResponse
    {
        $user = $this->user();
        if (!$this->isCsrfTokenValid('core-2fa-disable', $request->getPayload()->getString('_token'))) {
            throw $this->createAccessDeniedException('Invalid CSRF token.');
        }

        if (!$this->identity->allowsCode($user)) {
            $this->addFlash('error', 'core.login.error.throttled');

            return $this->redirectToRoute('core_account_two_factor', status: Response::HTTP_SEE_OTHER);
        }
        if (!$this->twoFactor->disable($user, $request->getPayload()->getString('code'))) {
            $this->addFlash('error', 'core.two_factor.invalid_code');

            return $this->redirectToRoute('core_account_two_factor', status: Response::HTTP_SEE_OTHER);
        }

        $this->tokens->revokeLogins($user);
        $this->addFlash('success', 'core.two_factor.disabled');

        return $this->redirectToRoute('core_login', status: Response::HTTP_SEE_OTHER);
    }

    private function user(): AbstractUser
    {
        if (!$this->twoFactor->isEnabled()) {
            throw $this->createNotFoundException('Two-factor authentication is disabled.');
        }

        $user = $this->getUser();
        if (!$user instanceof AbstractUser) {
            throw $this->createAccessDeniedException();
        }

        return $user;
    }
}

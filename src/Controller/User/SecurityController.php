<?php

declare(strict_types=1);

namespace CrudKit\Bundle\Controller\User;

use CrudKit\Bundle\User\TwoFactorManager;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Security\Core\Exception\AuthenticationException;
use Symfony\Component\Security\Core\Exception\TooManyLoginAttemptsAuthenticationException;
use Symfony\Component\Security\Core\User\UserInterface;
use Symfony\Component\Security\Http\Authentication\AuthenticationUtils;

/**
 * Login form of the back-office. The firewall does the work (form_login, see the security section
 * of the README): this controller only renders the form and a generic error.
 */
final class SecurityController extends AbstractController
{
    public function login(
        AuthenticationUtils $authenticationUtils,
        #[Autowire(param: 'crud_kit.password_reset.enabled')]
        bool $passwordResetEnabled,
        TwoFactorManager $twoFactor,
    ): Response {
        if ($this->getUser() instanceof UserInterface) {
            return $this->redirectToRoute('core_home');
        }

        $error = $authenticationUtils->getLastAuthenticationError();

        // One message for every failure (unknown e-mail, wrong password, disabled account...):
        // the form must not tell which accounts exist. Only throttling gets its own message.
        $errorKey = match (true) {
            !$error instanceof AuthenticationException => null,
            $error instanceof TooManyLoginAttemptsAuthenticationException => 'core.login.error.throttled',
            default => 'core.login.error.invalid',
        };

        $response = $this->render('@CrudKit/security/login.html.twig', [
            'last_email' => $authenticationUtils->getLastUsername(),
            'error_key' => $errorKey,
            'password_reset_enabled' => $passwordResetEnabled,
            'accepts_code' => $twoFactor->acceptsCodeAlone(),
        ]);

        // A login page is never cached nor indexed
        $response->headers->set('X-Robots-Tag', 'noindex, nofollow');

        if ($error instanceof AuthenticationException) {
            $response->setStatusCode($error instanceof TooManyLoginAttemptsAuthenticationException ? Response::HTTP_TOO_MANY_REQUESTS : Response::HTTP_UNAUTHORIZED);
        }

        return $response;
    }

    public function logout(): never
    {
        throw new \LogicException('Intercepted by the logout key of the firewall.');
    }
}

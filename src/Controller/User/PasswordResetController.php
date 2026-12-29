<?php

declare(strict_types=1);

namespace CrudKit\Bundle\Controller\User;

use CrudKit\Bundle\Entity\User\AbstractUser;
use CrudKit\Bundle\Form\User\ForgotPasswordType;
use CrudKit\Bundle\Form\User\ResetPasswordType;
use CrudKit\Bundle\User\PasswordResetMailer;
use CrudKit\Bundle\User\PasswordResetManager;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * "Forgot your password?" flow. The answer never tells whether an account exists, both the
 * address and the client IP are rate limited, and the token leaves the URL at the first visit.
 */
final class PasswordResetController extends AbstractController
{
    private const string SESSION_TOKEN = '_crud_kit_reset_token';

    public function __construct(
        private readonly PasswordResetManager $passwordResetManager,
        private readonly PasswordResetMailer $resetMailer,
        #[Autowire(param: 'crud_kit.password_reset.enabled')]
        private readonly bool $enabled,
    ) {
    }

    public function forgot(Request $request): Response
    {
        $this->assertEnabled();
        $form = $this->createForm(ForgotPasswordType::class);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $email = $form->get('email')->getData();
            if (\is_string($email) && $this->resetMailer->allows($email, (string) $request->getClientIp())) {
                $this->resetMailer->send($email);
            }

            // Same answer for every address, known or not, throttled or not
            $this->addFlash('success', 'core.password.sent');

            return $this->redirectToRoute('core_password_forgot', status: Response::HTTP_SEE_OTHER);
        }

        return $this->render('@CrudKit/password/forgot.html.twig', ['form' => $form], $form->isSubmitted() ? new Response(status: 422) : null);
    }

    /**
     * Link of the e-mail: keeps the token in the session and drops it from the URL, so it does
     * not stay in the history nor reach another site.
     */
    public function token(Request $request, string $token): RedirectResponse
    {
        $this->assertEnabled();
        $request->getSession()->set(self::SESSION_TOKEN, $token);

        return $this->redirectToRoute('core_password_reset');
    }

    public function reset(Request $request): Response
    {
        $this->assertEnabled();
        $session = $request->getSession();
        $token = $session->get(self::SESSION_TOKEN);
        $user = \is_string($token) ? $this->passwordResetManager->findUser($token) : null;
        if (!$user instanceof AbstractUser) {
            $session->remove(self::SESSION_TOKEN);

            return $this->render('@CrudKit/password/invalid.html.twig', [], new Response(status: Response::HTTP_BAD_REQUEST));
        }

        $form = $this->createForm(ResetPasswordType::class);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $password = $form->get('password')->getData();
            if (\is_string($password)) {
                $this->passwordResetManager->reset($user, $password);
                $session->remove(self::SESSION_TOKEN);
                $this->addFlash('success', 'core.password.changed');

                return $this->redirectToRoute('core_login', status: Response::HTTP_SEE_OTHER);
            }
        }

        return $this->render('@CrudKit/password/reset.html.twig', ['form' => $form], $form->isSubmitted() ? new Response(status: 422) : null);
    }

    private function assertEnabled(): void
    {
        if (!$this->enabled) {
            throw $this->createNotFoundException('The password reset is disabled.');
        }
    }
}

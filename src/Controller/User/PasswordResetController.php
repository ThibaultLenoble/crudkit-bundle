<?php

declare(strict_types=1);

namespace Tlenoble\CoreBundle\Controller\User;

use Symfony\Bridge\Twig\Mime\TemplatedEmail;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\DependencyInjection\Attribute\Target;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\Address;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Contracts\Translation\TranslatorInterface;
use Tlenoble\CoreBundle\Entity\User\AbstractUser;
use Tlenoble\CoreBundle\Form\User\ForgotPasswordType;
use Tlenoble\CoreBundle\Form\User\ResetPasswordType;
use Tlenoble\CoreBundle\User\PasswordResetManager;

/**
 * "Forgot your password?" flow. The answer never tells whether an account exists, both the
 * address and the client IP are rate limited, and the token leaves the URL at the first visit.
 */
final class PasswordResetController extends AbstractController
{
    private const string SESSION_TOKEN = '_tlenoble_core_reset_token';

    public function __construct(
        private readonly PasswordResetManager $passwordResetManager,
        private readonly MailerInterface $mailer,
        private readonly TranslatorInterface $translator,
        #[Target('tlenoble_core_password_reset_email.limiter')]
        private readonly RateLimiterFactoryInterface $emailLimiter,
        #[Target('tlenoble_core_password_reset_ip.limiter')]
        private readonly RateLimiterFactoryInterface $ipLimiter,
        #[Autowire(param: 'tlenoble_core.password_reset.from_email')]
        private readonly string $fromEmail,
        #[Autowire(param: 'tlenoble_core.password_reset.from_name')]
        private readonly string $fromName,
        #[Autowire(param: 'tlenoble_core.password_reset.enabled')]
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
            if (\is_string($email)) {
                $this->sendLink($email, (string) $request->getClientIp());
            }

            // Same answer for every address, known or not, throttled or not
            $this->addFlash('success', 'core.password.sent');

            return $this->redirectToRoute('core_password_forgot', status: Response::HTTP_SEE_OTHER);
        }

        return $this->noStore($this->render('@TlenobleCore/password/forgot.html.twig', ['form' => $form], $form->isSubmitted() ? new Response(status: 422) : null));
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

            return $this->noStore($this->render('@TlenobleCore/password/invalid.html.twig', [], new Response(status: Response::HTTP_BAD_REQUEST)));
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

        return $this->noStore($this->render('@TlenobleCore/password/reset.html.twig', ['form' => $form], $form->isSubmitted() ? new Response(status: 422) : null));
    }

    private function sendLink(string $email, string $ip): void
    {
        $byEmail = $this->emailLimiter->create(mb_strtolower(trim($email)))->consume();
        $byIp = $this->ipLimiter->create($ip)->consume();
        if (!$byEmail->isAccepted() || !$byIp->isAccepted()) {
            return;
        }

        $result = $this->passwordResetManager->request($email);
        if (null === $result) {
            return;
        }

        [$user, $token] = $result;
        $locale = $user->getLocale();
        $message = new TemplatedEmail()
            ->from(new Address($this->fromEmail, $this->fromName))
            ->to($user->getEmail())
            ->subject($this->translator->trans('core.password.email.subject', [], 'TlenobleCore', $locale))
            ->htmlTemplate('@TlenobleCore/email/password_reset.html.twig')
            ->textTemplate('@TlenobleCore/email/password_reset.txt.twig')
            ->context([
                'url' => $this->generateUrl('core_password_reset_token', ['token' => $token], UrlGeneratorInterface::ABSOLUTE_URL),
                'minutes' => intdiv($this->passwordResetManager->lifetime(), 60),
            ]);
        if (null !== $locale) {
            $message->locale($locale);
        }

        $this->mailer->send($message);
    }

    private function assertEnabled(): void
    {
        if (!$this->enabled) {
            throw $this->createNotFoundException('The password reset is disabled.');
        }
    }

    private function noStore(Response $response): Response
    {
        $response->setPrivate();
        $response->headers->addCacheControlDirective('no-store');
        $response->headers->set('X-Robots-Tag', 'noindex, nofollow');

        return $response;
    }
}

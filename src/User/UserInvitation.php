<?php

declare(strict_types=1);

namespace CrudKit\Bundle\User;

use CrudKit\Bundle\Entity\User\AbstractUser;
use Symfony\Bridge\Twig\Mime\TemplatedEmail;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\Address;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Invitation e-mail of a new user: a link, valid a week, to choose the password (the page of a
 * password reset). Needs crud_kit.password_reset, which gives the sender.
 */
final class UserInvitation
{
    public function __construct(
        private readonly PasswordResetManager $passwordResetManager,
        private readonly MailerInterface $mailer,
        private readonly TranslatorInterface $translator,
        private readonly UrlGeneratorInterface $urlGenerator,
        #[Autowire(param: 'crud_kit.password_reset.from_email')]
        private readonly string $fromEmail,
        #[Autowire(param: 'crud_kit.password_reset.from_name')]
        private readonly string $fromName,
        #[Autowire(param: 'crud_kit.password_reset.enabled')]
        private readonly bool $enabled,
    ) {
    }

    public function isEnabled(): bool
    {
        return $this->enabled;
    }

    /**
     * Sends the invitation of a saved user (a new one, or one who never chose a password).
     */
    public function send(AbstractUser $user): void
    {
        if (!$this->enabled) {
            throw new \LogicException('Invitations need crud_kit.password_reset to be enabled.');
        }

        $token = $this->passwordResetManager->startInvitation($user);
        $locale = $user->getLocale();
        $message = new TemplatedEmail()
            ->from(new Address($this->fromEmail, $this->fromName))
            ->to($user->getEmail())
            ->subject($this->translator->trans('core.invitation.email.subject', [], 'CrudKit', $locale))
            ->htmlTemplate('@CrudKit/email/invitation.html.twig')
            ->textTemplate('@CrudKit/email/invitation.txt.twig')
            ->context([
                'url' => $this->urlGenerator->generate('core_password_reset_token', ['token' => $token], UrlGeneratorInterface::ABSOLUTE_URL),
                'days' => intdiv(PasswordResetManager::INVITATION_LIFETIME, 86400),
                'address' => $user->getEmail(),
            ]);
        if (null !== $locale) {
            $message->locale($locale);
        }

        $this->mailer->send($message);
    }
}

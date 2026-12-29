<?php

declare(strict_types=1);

namespace CrudKit\Bundle\User;

use CrudKit\Bundle\Security\Http\ClientIp;
use Symfony\Bridge\Twig\Mime\TemplatedEmail;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\DependencyInjection\Attribute\Target;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\Address;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Sends the "forgot your password?" e-mail. Says nothing about what it did: whoever asks must not
 * learn which addresses have an account.
 */
final class PasswordResetMailer
{
    public function __construct(
        private readonly PasswordResetManager $passwordResetManager,
        private readonly PasswordLink $link,
        private readonly UserLookup $lookup,
        private readonly AfterResponse $afterResponse,
        private readonly MailerInterface $mailer,
        private readonly TranslatorInterface $translator,
        #[Target('crud_kit_password_reset_email.limiter')]
        private readonly RateLimiterFactoryInterface $emailLimiter,
        #[Target('crud_kit_password_reset_ip.limiter')]
        private readonly RateLimiterFactoryInterface $ipLimiter,
        #[Autowire(param: 'crud_kit.password_reset.from_email')]
        private readonly string $fromEmail,
        #[Autowire(param: 'crud_kit.password_reset.from_name')]
        private readonly string $fromName,
    ) {
    }

    /**
     * Counts one e-mail asked by an anonymous visitor, for the address and for the client IP.
     */
    public function allows(string $email, string $ip): bool
    {
        $byEmail = $this->emailLimiter->create($this->lookup->key($email))->consume();
        $byIp = $this->ipLimiter->create(ClientIp::network($ip))->consume();

        return $byEmail->isAccepted() && $byIp->isAccepted();
    }

    /**
     * Sends the link to a known, enabled account, once the answer left; does nothing for any
     * other address.
     */
    public function send(string $email): void
    {
        $this->afterResponse->run(fn () => $this->sendNow($email));
    }

    private function sendNow(string $email): void
    {
        $result = $this->passwordResetManager->request($email);
        if (null === $result) {
            return;
        }

        [$user, $token] = $result;
        $locale = $user->getLocale();
        $message = new TemplatedEmail()
            ->from(new Address($this->fromEmail, $this->fromName))
            ->to($user->getEmail())
            ->subject($this->translator->trans('core.password.email.subject', [], 'CrudKit', $locale))
            ->htmlTemplate('@CrudKit/email/password_reset.html.twig')
            ->textTemplate('@CrudKit/email/password_reset.txt.twig')
            ->context(['url' => $this->link->create($token), 'minutes' => intdiv($this->passwordResetManager->lifetime(), 60)]);
        if (null !== $locale) {
            $message->locale($locale);
        }

        $this->mailer->send($message);
    }
}

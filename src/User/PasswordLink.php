<?php

declare(strict_types=1);

namespace CrudKit\Bundle\User;

use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

/**
 * Link of the e-mails that let someone choose a password: the page of the front end set in
 * crud_kit.password_reset.url, or the one of the back-office.
 */
final class PasswordLink
{
    public function __construct(
        private readonly UrlGeneratorInterface $urlGenerator,
        #[Autowire(param: 'crud_kit.password_reset.url')]
        private readonly ?string $url,
    ) {
    }

    public function create(#[\SensitiveParameter] string $token): string
    {
        return null !== $this->url
            ? str_replace('{token}', rawurlencode($token), $this->url)
            : $this->urlGenerator->generate('core_password_reset_token', ['token' => $token], UrlGeneratorInterface::ABSOLUTE_URL);
    }
}

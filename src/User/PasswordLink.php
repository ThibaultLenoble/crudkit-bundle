<?php

declare(strict_types=1);

namespace CrudKit\Bundle\User;

use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

/**
 * Link of the e-mails that let someone choose a password: the page of the front end set in
 * crud_kit.password_reset.url, or the one of the back-office.
 *
 * Its host never comes from the request alone: anyone can ask a reset for someone else with a
 * forged Host header, and would receive the token of whoever follows the link.
 */
final class PasswordLink
{
    /**
     * @param list<string>|string|null $trustedHosts
     */
    public function __construct(
        private readonly UrlGeneratorInterface $urlGenerator,
        #[Autowire(param: 'crud_kit.password_reset.url')]
        private readonly ?string $url,
        #[Autowire(param: 'kernel.trusted_hosts')]
        private readonly array|string|null $trustedHosts,
        #[Autowire(param: 'router.request_context.base_url')]
        private readonly ?string $defaultUri,
    ) {
    }

    public function create(#[\SensitiveParameter] string $token): string
    {
        if (null !== $this->url) {
            return str_replace('{token}', rawurlencode($token), $this->url);
        }
        // Symfony refused any other host
        if ([] !== array_diff((array) $this->trustedHosts, [''])) {
            return $this->urlGenerator->generate('core_password_reset_token', ['token' => $token], UrlGeneratorInterface::ABSOLUTE_URL);
        }

        $default = parse_url((string) $this->defaultUri);
        if (!\is_array($default) || !isset($default['host'])) {
            throw new \LogicException('The links of the e-mails need the address of the site: set framework.router.default_uri, or framework.trusted_hosts.');
        }

        return ($default['scheme'] ?? 'https') . '://' . $default['host'] . (isset($default['port']) ? ':' . $default['port'] : '')
            . $this->urlGenerator->generate('core_password_reset_token', ['token' => $token]);
    }
}

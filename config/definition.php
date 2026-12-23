<?php

declare(strict_types=1);

use CrudKit\Bundle\Entity\User\AbstractUser;
use CrudKit\Bundle\Security\Http\ContentSecurityPolicy;
use Symfony\Component\Config\Definition\Configurator\DefinitionConfigurator;

return static function (DefinitionConfigurator $definition): void {
    $definition->rootNode()
        ->children()
            ->scalarNode('user_class')
                ->info('The application user entity, extending CrudKit\\Bundle\\Entity\\User\\AbstractUser.')
                ->isRequired()
                ->cannotBeEmpty()
                ->validate()
                    ->ifTrue(static fn (mixed $class): bool => !is_string($class) || !is_subclass_of($class, AbstractUser::class))
                    ->thenInvalid('The user class %s must exist and extend ' . AbstractUser::class . '.')
                ->end()
            ->end()
            ->scalarNode('route_prefix')
                ->info('URL prefix of the back-office, e.g. "/admin".')
                ->defaultValue('/admin')
                ->cannotBeEmpty()
                ->validate()
                    // A path segment list only: no scheme, host, query, traversal or trailing slash
                    ->ifTrue(static fn (mixed $prefix): bool => !is_string($prefix) || 1 !== preg_match('#^(/[a-z0-9][a-z0-9_-]*)+$#', $prefix))
                    ->thenInvalid('The route prefix must look like "/admin" (lowercase segments, no trailing slash), %s given.')
                ->end()
            ->end()
            ->arrayNode('password_reset')
                ->info('"Forgot your password?" by e-mail. Needs symfony/mailer configured.')
                ->canBeEnabled()
                ->children()
                    ->scalarNode('from_email')
                        ->info('Sender of the reset e-mails.')
                        ->defaultNull()
                    ->end()
                    ->scalarNode('from_name')->defaultValue('Back-office')->end()
                    ->integerNode('lifetime')
                        ->info('Validity of a reset link, in seconds.')
                        ->defaultValue(3600)
                        ->min(300)
                        ->max(86400)
                    ->end()
                ->end()
                ->validate()
                    ->ifTrue(static function (array $reset): bool {
                        $from = $reset['from_email'] ?? null;

                        return true === ($reset['enabled'] ?? false) && (!is_string($from) || false === filter_var($from, \FILTER_VALIDATE_EMAIL));
                    })
                    ->thenInvalid('password_reset.from_email must be a valid e-mail address when the password reset is enabled.')
                ->end()
            ->end()
            ->arrayNode('brand')
                ->info('Name, logo and colour of the back-office and of its e-mails.')
                ->addDefaultsIfNotSet()
                ->children()
                    ->scalarNode('name')->defaultValue('Back-office')->cannotBeEmpty()->end()
                    ->scalarNode('logo')
                        ->info('Asset path of the logo (AssetMapper logical path or public path), e.g. "images/logo.svg".')
                        ->defaultNull()
                        ->validate()
                            ->ifTrue(static fn (mixed $logo): bool => null !== $logo
                                && (!is_string($logo) || 1 !== preg_match('#^[A-Za-z0-9_./-]+$#', $logo) || str_contains($logo, '..')))
                            ->thenInvalid('The logo must be a plain asset path.')
                        ->end()
                    ->end()
                    ->scalarNode('color')
                        ->info('Main colour, as #rrggbb.')
                        ->defaultValue('#2f6fd6')
                        ->validate()
                            ->ifTrue(static fn (mixed $color): bool => !is_string($color) || 1 !== preg_match('/^#[0-9a-fA-F]{6}$/', $color))
                            ->thenInvalid('The colour must look like #2f6fd6.')
                        ->end()
                    ->end()
                ->end()
            ->end()
            ->arrayNode('dashboard')
                ->addDefaultsIfNotSet()
                ->children()
                    ->booleanNode('menu_tiles')
                        ->info('Show one tile per menu entry under the widgets of the dashboard.')
                        ->defaultTrue()
                    ->end()
                ->end()
            ->end()
            ->arrayNode('two_factor')
                ->info('Two-factor authentication (TOTP app + backup codes) that each user can turn on. Needs SchebTwoFactorBundle registered.')
                ->canBeEnabled()
                ->children()
                    ->scalarNode('issuer')->info('Name shown in the authentication app.')->defaultValue('Back-office')->end()
                ->end()
            ->end()
            ->arrayNode('api')
                ->info('JSON API of the resources declared with ->api().')
                ->addDefaultsIfNotSet()
                ->children()
                    ->scalarNode('role')
                        ->info('Role needed for any API call, the OpenAPI document included, on top of the role of each action.')
                        ->defaultValue('ROLE_API')
                        ->validate()
                            ->ifTrue(static fn (mixed $role): bool => !is_string($role) || 1 !== preg_match('/^ROLE_[A-Z0-9_]+$/', $role))
                            ->thenInvalid('The API role must look like ROLE_SOMETHING.')
                        ->end()
                    ->end()
                    ->integerNode('rate_limit')
                        ->info('Requests per minute and per user.')
                        ->defaultValue(600)
                        ->min(1)
                    ->end()
                ->end()
            ->end()
            ->arrayNode('security_headers')
                ->info('Security headers added to every response (CSP with nonce, HSTS, framing, referrer...).')
                ->canBeDisabled()
                ->children()
                    ->integerNode('hsts_max_age')
                        ->info('Strict-Transport-Security max-age in seconds, sent over HTTPS only. 0 disables it.')
                        ->defaultValue(31_536_000)
                        ->min(0)
                    ->end()
                    ->arrayNode('csp')
                        ->info('Sources added to the default policy, per directive, e.g. {img-src: ["https://cdn.example.com"]}.')
                        ->useAttributeAsKey('directive')
                        // Directives keep their hyphen: "img-src", not "img_src"
                        ->normalizeKeys(false)
                        ->arrayPrototype()
                            ->scalarPrototype()->cannotBeEmpty()->end()
                        ->end()
                        ->validate()
                            ->ifTrue(static fn (array $csp): bool => [] !== array_diff(array_keys($csp), ContentSecurityPolicy::DIRECTIVES))
                            ->thenInvalid('Unknown CSP directive in %s. Allowed: ' . implode(', ', ContentSecurityPolicy::DIRECTIVES) . '.')
                        ->end()
                        ->validate()
                            ->ifTrue(static function (array $csp): bool {
                                foreach ($csp as $sources) {
                                    if (!is_array($sources)) {
                                        return true;
                                    }
                                    foreach ($sources as $source) {
                                        if (in_array(is_string($source) ? strtolower($source) : $source, ContentSecurityPolicy::FORBIDDEN_SOURCES, true)) {
                                            return true;
                                        }
                                    }
                                }

                                return false;
                            })
                            ->thenInvalid('A CSP source in %s is not allowed: ' . implode(', ', ContentSecurityPolicy::FORBIDDEN_SOURCES) . ' would defeat the policy.')
                        ->end()
                    ->end()
                ->end()
            ->end()
        ->end();
};

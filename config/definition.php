<?php

declare(strict_types=1);

use Symfony\Component\Config\Definition\Configurator\DefinitionConfigurator;
use Tlenoble\CoreBundle\Entity\AbstractUser;
use Tlenoble\CoreBundle\Security\Http\ContentSecurityPolicy;

return static function (DefinitionConfigurator $definition): void {
    $definition->rootNode()
        ->children()
            ->scalarNode('user_class')
                ->info('The application user entity, extending Tlenoble\\CoreBundle\\Entity\\AbstractUser.')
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

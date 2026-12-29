<?php

declare(strict_types=1);

namespace CrudKit\Bundle;

use CrudKit\Bundle\Access\AsPermission;
use CrudKit\Bundle\Access\SecurityModel;
use CrudKit\Bundle\DependencyInjection\Access\PermissionPass;
use CrudKit\Bundle\DependencyInjection\Access\RoleHierarchyPass;
use CrudKit\Bundle\DependencyInjection\Audit\AuditPass;
use CrudKit\Bundle\DependencyInjection\Http\ControllerRoutePass;
use CrudKit\Bundle\DependencyInjection\Resource\ResourcePass;
use CrudKit\Bundle\DependencyInjection\Ui\DashboardPass;
use CrudKit\Bundle\DependencyInjection\Ui\MenuPass;
use CrudKit\Bundle\DependencyInjection\Ui\SlotPass;
use CrudKit\Bundle\Entity\User\AbstractUser;
use CrudKit\Bundle\EventListener\Http\SecurityHeadersSubscriber;
use CrudKit\Bundle\EventListener\User\EncryptedUserListener;
use CrudKit\Bundle\Resource\Bulk\AsBulkAction;
use CrudKit\Bundle\Resource\Bulk\BulkActionInterface;
use CrudKit\Bundle\Resource\Filter\AsFilterType;
use CrudKit\Bundle\Resource\Filter\FilterTypeInterface;
use CrudKit\Bundle\Resource\ResourceInterface;
use CrudKit\Bundle\Security\Http\ContentSecurityPolicy;
use CrudKit\Bundle\Ui\Dashboard\AsDashboardWidget;
use CrudKit\Bundle\Ui\Menu\AsMenuItem;
use CrudKit\Bundle\Ui\Slot\AsSlotContent;
use Symfony\Component\Config\Definition\Configurator\DefinitionConfigurator;
use Symfony\Component\DependencyInjection\ChildDefinition;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\HttpKernel\Bundle\AbstractBundle;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken;
use Symfony\Component\Security\Http\Authenticator\Token\PostAuthenticationToken;

final class CrudKitBundle extends AbstractBundle
{
    #[\Override]
    protected string $extensionAlias = 'crud_kit';

    public function build(ContainerBuilder $container): void
    {
        $container->addCompilerPass(new ResourcePass());
        // After ResourcePass: reads the compiled definitions
        $container->addCompilerPass(new AuditPass());
        $container->addCompilerPass(new RoleHierarchyPass());
        $container->addCompilerPass(new MenuPass());
        $container->addCompilerPass(new SlotPass());
        $container->addCompilerPass(new DashboardPass());
        $container->addCompilerPass(new PermissionPass());
        // After the autoconfiguration (priority 100) that adds the tag, before the RoutingControllerPass that reads it
        $container->addCompilerPass(new ControllerRoutePass(), priority: 10);
    }

    public function configure(DefinitionConfigurator $definition): void
    {
        $definition->import('../config/definition.php');
    }

    /**
     * Doctrine mapping of the core entities, snake_case columns and the password hasher of its
     * users. All plain defaults: the application configuration still wins.
     */
    public function prependExtension(ContainerConfigurator $container, ContainerBuilder $builder): void
    {
        $builder->prependExtensionConfig('doctrine', [
            'orm' => [
                // created_at, not createdAt: the default of Symfony applications
                'naming_strategy' => 'doctrine.orm.naming_strategy.underscore_number_aware',
                'mappings' => [
                    'CrudKitBundle' => [
                        'type' => 'attribute',
                        'is_bundle' => false,
                        'dir' => __DIR__ . '/Entity',
                        'prefix' => 'CrudKit\\Bundle\\Entity',
                    ],
                ],
            ],
        ]);

        // API tokens point to AbstractUser: resolved to the application user class
        $userClass = null;
        $encryption = [];
        $apiRateLimit = 600;
        foreach ($builder->getExtensionConfig($this->extensionAlias) as $raw) {
            if (!\is_array($raw)) {
                continue;
            }
            $userClass = \is_string($raw['user_class'] ?? null) ? $raw['user_class'] : $userClass;
            if (isset($raw['encryption'])) {
                $encryption = [...$encryption, ...\is_array($raw['encryption']) ? ['enabled' => true, ...$raw['encryption']] : ['enabled' => $raw['encryption']]];
            }
            $api = $raw['api'] ?? null;
            $apiRateLimit = \is_array($api) && \is_int($api['rate_limit'] ?? null) ? $api['rate_limit'] : $apiRateLimit;
        }
        if (null !== $userClass) {
            $builder->prependExtensionConfig('doctrine', ['orm' => ['resolve_target_entities' => [AbstractUser::class => $userClass]]]);
        }

        if (true === ($encryption['enabled'] ?? null)) {
            if (!$builder->hasExtension('key_management')) {
                throw new \LogicException('crud_kit.encryption needs the KeyManagementBundle: composer require symfony/key-management symfony/doctrine-dbal-key-management symfony/doctrine-orm-key-management.');
            }
            $builder->prependExtensionConfig('key_management', ['doctrine_dbal' => ['types' => [
                EncryptedUserListener::TYPE => ['type' => 'string', 'key' => \is_string($encryption['key'] ?? null) ? $encryption['key'] : 'app'],
            ]]]);
        }

        $builder->prependExtensionConfig('twig', ['form_themes' => ['@CrudKit/form/layout.html.twig']]);

        // Anonymous components of the bundle: <twig:CrudKit:Button>, from templates/components/
        if ($builder->hasExtension('twig_component')) {
            $builder->prependExtensionConfig('twig_component', [
                'anonymous_template_directory' => 'components/',
                'defaults' => ['CrudKit\\Bundle\\Twig\\Component\\' => '@CrudKit/components/'],
            ]);
        }

        // Stylesheets and icons of the bundle, served by AssetMapper (no build step)
        $builder->prependExtensionConfig('framework', [
            'asset_mapper' => ['paths' => [__DIR__ . '/../assets' => 'crud_kit']],
        ]);

        $builder->prependExtensionConfig('framework', [
            // Roles and permissions of the back-office, read on every request
            'cache' => ['pools' => [SecurityModel::CACHE_POOL => ['adapter' => 'cache.app']]],
            'rate_limiter' => [
                'crud_kit_api' => ['policy' => 'sliding_window', 'limit' => $apiRateLimit, 'interval' => '1 minute'],
                'crud_kit_two_factor' => ['policy' => 'fixed_window', 'limit' => 5, 'interval' => '15 minutes'],
                // A code alone opens the account: few attempts, and few a day, however many clients try
                'crud_kit_code_login' => ['policy' => 'fixed_window', 'limit' => 5, 'interval' => '15 minutes'],
                'crud_kit_code_login_day' => ['policy' => 'sliding_window', 'limit' => 20, 'interval' => '1 day'],
                // Longer than a code stays valid: each one works once
                'crud_kit_code_reuse' => ['policy' => 'fixed_window', 'limit' => 1, 'interval' => '2 minutes'],
                // Login through the API, as login_throttling does for the form
                'crud_kit_login' => ['policy' => 'fixed_window', 'limit' => 5, 'interval' => '15 minutes'],
                'crud_kit_login_ip' => ['policy' => 'fixed_window', 'limit' => 25, 'interval' => '15 minutes'],
                // A policy may ask for a code given by the user
                'crud_kit_impersonation' => ['policy' => 'fixed_window', 'limit' => 10, 'interval' => '15 minutes'],
                // Search as one types: a few requests per field, many fields a day
                'crud_kit_autocomplete' => ['policy' => 'sliding_window', 'limit' => 120, 'interval' => '1 minute'],
                // Password reset requests: per address (no mail bombing of one inbox) and per client IP
                'crud_kit_password_reset_email' => ['policy' => 'sliding_window', 'limit' => 3, 'interval' => '1 hour'],
                'crud_kit_password_reset_ip' => ['policy' => 'sliding_window', 'limit' => 20, 'interval' => '1 hour'],
            ],
        ]);

        if ($builder->hasExtension('scheb_two_factor')) {
            $builder->prependExtensionConfig('scheb_two_factor', [
                'security_tokens' => [UsernamePasswordToken::class, PostAuthenticationToken::class],
                'totp' => ['enabled' => true, 'leeway' => 10, 'template' => '@CrudKit/security/two_factor.html.twig'],
                'backup_codes' => ['enabled' => true],
                // Longer than a code stays valid: each one works once
                'code_reuse_cache' => 'cache.app',
                'code_reuse_cache_duration' => 120,
            ]);
        }

        // "auto" picks the best available algorithm (bcrypt or sodium) and its cost evolves with Symfony
        $builder->prependExtensionConfig('security', [
            'password_hashers' => [AbstractUser::class => 'auto'],
        ]);
    }

    /**
     * @param array<mixed> $config processed by config/definition.php
     */
    public function loadExtension(array $config, ContainerConfigurator $container, ContainerBuilder $builder): void
    {
        $container->import('../config/services.php');
        // The code generator writes files: development only
        if ($builder->hasParameter('kernel.debug') && true === $builder->getParameter('kernel.debug')) {
            $container->import('../config/maker.php');
        }
        $builder->registerForAutoconfiguration(ResourceInterface::class)->addTag(ResourcePass::TAG);
        $builder->registerAttributeForAutoconfiguration(AsMenuItem::class, self::menuItem(...));
        $builder->registerAttributeForAutoconfiguration(AsPermission::class, self::permission(...));
        $builder->registerAttributeForAutoconfiguration(AsFilterType::class, static function (ChildDefinition $definition, AsFilterType $type): void {
            $definition->addTag(FilterTypeInterface::TAG, ['name' => $type->name]);
        });
        $builder->registerAttributeForAutoconfiguration(AsBulkAction::class, static function (ChildDefinition $definition, AsBulkAction $action): void {
            $definition->addTag(BulkActionInterface::TAG, [
                'key' => $action->resource . '.' . $action->name,
                'resource' => $action->resource,
                'name' => $action->name,
                'label' => $action->label,
                'requires' => $action->requires->value,
                'translationDomain' => $action->translationDomain,
            ]);
        });
        $builder->registerAttributeForAutoconfiguration(AsDashboardWidget::class, static function (ChildDefinition $definition, AsDashboardWidget $widget): void {
            $definition->addTag(DashboardPass::TAG, ['template' => $widget->template, 'order' => $widget->order, 'wide' => $widget->wide, 'permission' => $widget->permission]);
        });
        $builder->registerAttributeForAutoconfiguration(AsSlotContent::class, static function (ChildDefinition $definition, AsSlotContent $content): void {
            $definition->addTag(SlotPass::TAG, ['slot' => $content->slot, 'template' => $content->template, 'priority' => $content->priority]);
        });

        $container->parameters()
            ->set('crud_kit.route_prefix', self::string($config, 'route_prefix'))
            ->set('crud_kit.user_class', self::string($config, 'user_class'));

        $container->parameters()->set('crud_kit.admin.enabled', false !== (self::array($config, 'admin')['enabled'] ?? null));

        $reset = self::array($config, 'password_reset');
        $container->parameters()
            ->set('crud_kit.password_reset.url', \is_string($reset['url'] ?? null) ? $reset['url'] : null)
            ->set('crud_kit.password_reset.enabled', true === ($reset['enabled'] ?? null))
            ->set('crud_kit.password_reset.from_email', \is_string($reset['from_email'] ?? null) ? $reset['from_email'] : '')
            ->set('crud_kit.password_reset.from_name', \is_string($reset['from_name'] ?? null) ? $reset['from_name'] : '')
            ->set('crud_kit.password_reset.lifetime', \is_int($reset['lifetime'] ?? null) ? $reset['lifetime'] : 3600);

        $brand = self::array($config, 'brand');
        $container->parameters()->set('crud_kit.brand', [
            'name' => \is_string($brand['name'] ?? null) ? $brand['name'] : 'Back-office',
            'logo' => \is_string($brand['logo'] ?? null) ? $brand['logo'] : null,
            'color' => \is_string($brand['color'] ?? null) ? strtolower($brand['color']) : '#2f6fd6',
        ]);

        $dashboard = self::array($config, 'dashboard');
        $container->parameters()->set('crud_kit.dashboard.menu_tiles', false !== ($dashboard['menu_tiles'] ?? null));

        $api = self::array($config, 'api');
        $container->parameters()->set('crud_kit.api.prefix', \is_string($api['prefix'] ?? null) ? $api['prefix'] : self::string($config, 'route_prefix') . '/api');
        $container->parameters()->set('crud_kit.api.role', \is_string($api['role'] ?? null) ? $api['role'] : 'ROLE_API');

        $container->parameters()->set('crud_kit.api.admin', true === ($api['admin'] ?? null));

        $auth = self::array($api, 'auth');
        $container->parameters()
            ->set('crud_kit.api.auth.enabled', true === ($auth['enabled'] ?? null))
            ->set('crud_kit.api.auth.registration', true === ($auth['registration'] ?? null))
            ->set('crud_kit.api.auth.token_lifetime', \is_int($auth['token_lifetime'] ?? null) ? $auth['token_lifetime'] : 604_800);

        $impersonation = self::array($config, 'impersonation');
        $container->parameters()
            ->set('crud_kit.impersonation.enabled', true === ($impersonation['enabled'] ?? null))
            ->set('crud_kit.impersonation.redirect_path', \is_string($impersonation['redirect_path'] ?? null) ? $impersonation['redirect_path'] : null);

        $encryption = self::array($config, 'encryption');
        $container->parameters()
            ->set('crud_kit.encryption.enabled', true === ($encryption['enabled'] ?? null))
            ->set('crud_kit.encryption.key', \is_string($encryption['key'] ?? null) ? $encryption['key'] : 'app')
            ->set('crud_kit.encryption.index_key', \is_string($encryption['index_key'] ?? null) ? $encryption['index_key'] : '');

        $container->parameters()->set('crud_kit.vault.enabled', true === (self::array($config, 'vault')['enabled'] ?? null));

        $twoFactor = self::array($config, 'two_factor');
        $container->parameters()
            // Without encryption, whoever reads the database can compute the codes: not enough alone
            ->set('crud_kit.two_factor.require_password', (bool) ($twoFactor['require_password'] ?? true !== ($encryption['enabled'] ?? null)))
            ->set('crud_kit.two_factor.enabled', true === ($twoFactor['enabled'] ?? null))
            ->set('crud_kit.two_factor.issuer', \is_string($twoFactor['issuer'] ?? null) ? $twoFactor['issuer'] : 'Back-office');

        $headers = self::array($config, 'security_headers');
        if (true !== ($headers['enabled'] ?? null)) {
            $container->services()->remove(SecurityHeadersSubscriber::class);
        } else {
            $container->services()->get(SecurityHeadersSubscriber::class)->arg('$hstsMaxAge', $headers['hsts_max_age'] ?? 0);
            $container->services()->get(ContentSecurityPolicy::class)->arg('$extraSources', $headers['csp'] ?? []);
        }
    }

    /**
     * @param array<mixed> $config
     */
    private static function string(array $config, string $key): string
    {
        $value = $config[$key] ?? null;
        if (!\is_string($value)) {
            throw new \LogicException(\sprintf('The "crud_kit.%s" option must be a string.', $key));
        }

        return $value;
    }

    /**
     * @param array<mixed> $config
     *
     * @return array<mixed>
     */
    private static function array(array $config, string $key): array
    {
        $value = $config[$key] ?? null;
        if (!\is_array($value)) {
            throw new \LogicException(\sprintf('The "crud_kit.%s" option must be an array.', $key));
        }

        return $value;
    }

    /**
     * #[AsMenuItem] on a controller action: the entry points to the route of that action.
     */
    private static function menuItem(ChildDefinition $definition, AsMenuItem $item, \ReflectionMethod $method): void
    {
        $route = $method->getAttributes(Route::class)[0] ?? null;
        $name = $route?->newInstance()->name;
        if (null === $name) {
            throw new \LogicException(\sprintf('#[AsMenuItem] on %s::%s() needs a #[Route] with a name on the same method.', $method->class, $method->name));
        }
        $prefix = ($method->getDeclaringClass()->getAttributes(Route::class)[0] ?? null)?->newInstance()->name ?? '';

        $definition->addTag(MenuPass::TAG, [
            'label' => $item->label,
            'route' => $prefix . $name,
            'group' => $item->group,
            'order' => $item->order,
            'icon' => $item->icon,
            'permission' => $item->permission,
            'translationDomain' => $item->translationDomain,
            // "app_report_" on the class: every action of the controller keeps the entry active
            'activeRoutePrefix' => $item->activeRoutePrefix ?? ('' !== $prefix ? $prefix : null),
        ]);
    }

    /**
     * #[AsPermission] on a class or on a method: declared once, wherever it sits.
     *
     * @param \ReflectionClass<object>|\ReflectionMethod $reflector
     */
    private static function permission(ChildDefinition $definition, AsPermission $permission, \ReflectionClass|\ReflectionMethod $reflector): void
    {
        $definition->addTag(PermissionPass::TAG, [
            'name' => $permission->name,
            'label' => $permission->label,
            'group' => $permission->group,
            'roles' => $permission->roles,
            'translationDomain' => $permission->translationDomain,
        ]);
    }
}

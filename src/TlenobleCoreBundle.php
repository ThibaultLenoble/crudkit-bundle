<?php

declare(strict_types=1);

namespace Tlenoble\CoreBundle;

use Symfony\Component\Config\Definition\Configurator\DefinitionConfigurator;
use Symfony\Component\DependencyInjection\ChildDefinition;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\HttpKernel\Bundle\AbstractBundle;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken;
use Symfony\Component\Security\Http\Authenticator\Token\PostAuthenticationToken;
use Tlenoble\CoreBundle\Access\AsPermission;
use Tlenoble\CoreBundle\Access\SecurityModel;
use Tlenoble\CoreBundle\DependencyInjection\Access\PermissionPass;
use Tlenoble\CoreBundle\DependencyInjection\Access\RoleHierarchyPass;
use Tlenoble\CoreBundle\DependencyInjection\Resource\ResourcePass;
use Tlenoble\CoreBundle\DependencyInjection\Ui\MenuPass;
use Tlenoble\CoreBundle\DependencyInjection\Ui\SlotPass;
use Tlenoble\CoreBundle\Entity\User\AbstractUser;
use Tlenoble\CoreBundle\EventListener\Http\SecurityHeadersSubscriber;
use Tlenoble\CoreBundle\Resource\Filter\AsFilterType;
use Tlenoble\CoreBundle\Resource\Filter\FilterTypeInterface;
use Tlenoble\CoreBundle\Resource\ResourceInterface;
use Tlenoble\CoreBundle\Security\Http\ContentSecurityPolicy;
use Tlenoble\CoreBundle\Ui\Menu\AsMenuItem;
use Tlenoble\CoreBundle\Ui\Slot\AsSlotContent;

final class TlenobleCoreBundle extends AbstractBundle
{
    #[\Override]
    protected string $extensionAlias = 'tlenoble_core';

    public function build(ContainerBuilder $container): void
    {
        $container->addCompilerPass(new ResourcePass());
        $container->addCompilerPass(new RoleHierarchyPass());
        $container->addCompilerPass(new MenuPass());
        $container->addCompilerPass(new SlotPass());
        $container->addCompilerPass(new PermissionPass());
    }

    public function configure(DefinitionConfigurator $definition): void
    {
        $definition->import('../config/definition.php');
    }

    /**
     * Doctrine mapping of the core entities and the password hasher of its users. Both are
     * plain defaults: the application configuration still wins.
     */
    public function prependExtension(ContainerConfigurator $container, ContainerBuilder $builder): void
    {
        $builder->prependExtensionConfig('doctrine', [
            'orm' => [
                'mappings' => [
                    'TlenobleCoreBundle' => [
                        'type' => 'attribute',
                        'is_bundle' => false,
                        'dir' => __DIR__ . '/Entity',
                        'prefix' => 'Tlenoble\\CoreBundle\\Entity',
                    ],
                ],
            ],
        ]);

        // API tokens point to AbstractUser: resolved to the application user class
        $userClass = null;
        $apiRateLimit = 600;
        foreach ($builder->getExtensionConfig($this->extensionAlias) as $raw) {
            if (!\is_array($raw)) {
                continue;
            }
            $userClass = \is_string($raw['user_class'] ?? null) ? $raw['user_class'] : $userClass;
            $api = $raw['api'] ?? null;
            $apiRateLimit = \is_array($api) && \is_int($api['rate_limit'] ?? null) ? $api['rate_limit'] : $apiRateLimit;
        }
        if (null !== $userClass) {
            $builder->prependExtensionConfig('doctrine', ['orm' => ['resolve_target_entities' => [AbstractUser::class => $userClass]]]);
        }

        $builder->prependExtensionConfig('twig', ['form_themes' => ['@TlenobleCore/form/layout.html.twig']]);

        // Anonymous components of the bundle: <twig:TlenobleCore:Button>, from templates/components/
        if ($builder->hasExtension('twig_component')) {
            $builder->prependExtensionConfig('twig_component', [
                'anonymous_template_directory' => 'components/',
                'defaults' => ['Tlenoble\\CoreBundle\\Twig\\Component\\' => '@TlenobleCore/components/'],
            ]);
        }

        // Stylesheets and icons of the bundle, served by AssetMapper (no build step)
        $builder->prependExtensionConfig('framework', [
            'asset_mapper' => ['paths' => [__DIR__ . '/../assets' => 'tlenoble_core']],
        ]);

        $builder->prependExtensionConfig('framework', [
            // Roles and permissions of the back-office, read on every request
            'cache' => ['pools' => [SecurityModel::CACHE_POOL => ['adapter' => 'cache.app']]],
            'rate_limiter' => [
                'tlenoble_core_api' => ['policy' => 'sliding_window', 'limit' => $apiRateLimit, 'interval' => '1 minute'],
                'tlenoble_core_two_factor' => ['policy' => 'fixed_window', 'limit' => 5, 'interval' => '15 minutes'],
                // Search as one types: a few requests per field, many fields a day
                'tlenoble_core_autocomplete' => ['policy' => 'sliding_window', 'limit' => 120, 'interval' => '1 minute'],
            ],
        ]);

        if ($builder->hasExtension('scheb_two_factor')) {
            $builder->prependExtensionConfig('scheb_two_factor', [
                'security_tokens' => [UsernamePasswordToken::class, PostAuthenticationToken::class],
                'totp' => ['enabled' => true, 'leeway' => 10, 'template' => '@TlenobleCore/security/two_factor.html.twig'],
                'backup_codes' => ['enabled' => true],
            ]);
        }

        // Password reset requests: per address (no mail bombing of one inbox) and per client IP
        $builder->prependExtensionConfig('framework', [
            'rate_limiter' => [
                'tlenoble_core_password_reset_email' => ['policy' => 'sliding_window', 'limit' => 3, 'interval' => '1 hour'],
                'tlenoble_core_password_reset_ip' => ['policy' => 'sliding_window', 'limit' => 20, 'interval' => '1 hour'],
            ],
        ]);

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
        $builder->registerAttributeForAutoconfiguration(AsSlotContent::class, static function (ChildDefinition $definition, AsSlotContent $content): void {
            $definition->addTag(SlotPass::TAG, ['slot' => $content->slot, 'template' => $content->template, 'priority' => $content->priority]);
        });

        $container->parameters()
            ->set('tlenoble_core.route_prefix', self::string($config, 'route_prefix'))
            ->set('tlenoble_core.user_class', self::string($config, 'user_class'));

        $reset = self::array($config, 'password_reset');
        $container->parameters()
            ->set('tlenoble_core.password_reset.enabled', true === ($reset['enabled'] ?? null))
            ->set('tlenoble_core.password_reset.from_email', \is_string($reset['from_email'] ?? null) ? $reset['from_email'] : '')
            ->set('tlenoble_core.password_reset.from_name', $reset['from_name'] ?? '')
            ->set('tlenoble_core.password_reset.lifetime', $reset['lifetime'] ?? 3600);

        $brand = self::array($config, 'brand');
        $container->parameters()->set('tlenoble_core.brand', [
            'name' => \is_string($brand['name'] ?? null) ? $brand['name'] : 'Back-office',
            'logo' => \is_string($brand['logo'] ?? null) ? $brand['logo'] : null,
            'color' => \is_string($brand['color'] ?? null) ? strtolower($brand['color']) : '#4f46e5',
        ]);

        $api = self::array($config, 'api');
        $container->parameters()->set('tlenoble_core.api.role', \is_string($api['role'] ?? null) ? $api['role'] : 'ROLE_API');

        $twoFactor = self::array($config, 'two_factor');
        $container->parameters()
            ->set('tlenoble_core.two_factor.enabled', true === ($twoFactor['enabled'] ?? null))
            ->set('tlenoble_core.two_factor.issuer', \is_string($twoFactor['issuer'] ?? null) ? $twoFactor['issuer'] : 'Back-office');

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
            throw new \LogicException(\sprintf('The "tlenoble_core.%s" option must be a string.', $key));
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
            throw new \LogicException(\sprintf('The "tlenoble_core.%s" option must be an array.', $key));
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

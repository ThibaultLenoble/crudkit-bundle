<?php

declare(strict_types=1);

use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Tlenoble\CoreBundle\User\PasswordResetManager;
use Tlenoble\CoreBundle\User\UserManager;
use Tlenoble\CoreBundle\User\UserProvider;

return static function (ContainerConfigurator $container): void {
    $services = $container->services()
        ->defaults()
            ->autowire()
            ->autoconfigure()
            ->private();

    $services->load('Tlenoble\\CoreBundle\\', '../src/')
        ->exclude([
            '../src/TlenobleCoreBundle.php',
            '../src/Entity/',
            '../src/User/InvalidUserException.php',
            '../src/Security/Permission/SecurityChangeException.php',
            '../src/Menu/{AsMenuItem,MenuItem,MenuGroup}.php',
            '../src/Slot/AsSlotContent.php',
            '../src/Security/Permission/AsPermission.php',
            '../src/DependencyInjection/',
            // Debug only: see config/maker.php
            '../src/Maker/',
            '../src/Resource/{Action,Field,ResourceDefinition}.php',
        ]);

    $services->get(UserManager::class)->arg('$userClass', '%tlenoble_core.user_class%');
    $services->get(UserProvider::class)->arg('$userClass', '%tlenoble_core.user_class%');
    $services->get(PasswordResetManager::class)
        ->arg('$userClass', '%tlenoble_core.user_class%')
        ->arg('$lifetime', '%tlenoble_core.password_reset.lifetime%');
};

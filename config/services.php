<?php

declare(strict_types=1);

use CrudKit\Bundle\Security\User\UserProvider;
use CrudKit\Bundle\User\PasswordResetManager;
use CrudKit\Bundle\User\UserManager;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Twig\Extra\CssInliner\CssInlinerExtension;

return static function (ContainerConfigurator $container): void {
    $services = $container->services()
        ->defaults()
            ->autowire()
            ->autoconfigure()
            ->private();

    $services->load('CrudKit\\Bundle\\', '../src/')
        ->exclude([
            '../src/CrudKitBundle.php',
            '../src/Entity/',
            '../src/Validator/{User/UniqueEmail,Vault/Sealed}.php',
            '../src/Vault/{SealedValue,VaultException,VaultPayload}.php',
            '../src/Audit/{AuditAction,AuditRecord}.php',
            '../src/Audit/Attribute/',
            '../src/User/{InvalidUserException,LoginException}.php',
            '../src/Access/SecurityChangeException.php',
            '../src/Ui/Menu/{AsMenuItem,MenuItem,MenuGroup}.php',
            '../src/Ui/Slot/AsSlotContent.php',
            '../src/Ui/Dashboard/AsDashboardWidget.php',
            '../src/Access/AsPermission.php',
            '../src/DependencyInjection/',
            // Debug only: see config/maker.php
            '../src/Maker/',
            '../src/Resource/{Action,Field,ResourceDefinition,SearchMode}.php',
            '../src/Resource/Attribute/',
            '../src/Resource/Filter/{AsFilterType,FilterField}.php',
            '../src/Resource/Bulk/AsBulkAction.php',
        ]);

    // inline_css filter of the e-mails; same id as twig/extra-bundle, so never registered twice
    $services->set('twig.extension.cssinliner', CssInlinerExtension::class);

    $services->get(UserManager::class)->arg('$userClass', '%crud_kit.user_class%');
    $services->get(UserProvider::class)->arg('$userClass', '%crud_kit.user_class%');
    $services->get(PasswordResetManager::class)
        ->arg('$userClass', '%crud_kit.user_class%')
        ->arg('$lifetime', '%crud_kit.password_reset.lifetime%');
};

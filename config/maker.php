<?php

declare(strict_types=1);

use CrudKit\Bundle\Maker\MakeResourceCommand;
use CrudKit\Bundle\Maker\SkeletonRenderer;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;

/*
 * make:core:resource and its generators: loaded in debug only, never in production.
 */
return static function (ContainerConfigurator $container): void {
    $services = $container->services()
        ->defaults()
            ->autowire()
            ->autoconfigure();

    $services->load('CrudKit\\Bundle\\Maker\\', '../src/Maker/')
        ->exclude('../src/Maker/{FieldSpec,ResourceBlueprint,GeneratedFile}.php');

    $services->set(SkeletonRenderer::class)->arg('$projectDir', '%kernel.project_dir%');
    $services->set(MakeResourceCommand::class)->arg('$projectDir', '%kernel.project_dir%');
};

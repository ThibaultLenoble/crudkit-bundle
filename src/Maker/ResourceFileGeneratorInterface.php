<?php

declare(strict_types=1);

namespace Tlenoble\CoreBundle\Maker;

use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;

/**
 * One kind of file written by make:core:resource. Implement it in an application to add a file
 * (a voter, fixtures...), decorate a core generator to change one, or skip one with --skip.
 */
#[AutoconfigureTag(self::TAG)]
interface ResourceFileGeneratorInterface
{
    public const string TAG = 'tlenoble_core.resource_generator';

    /**
     * Short name, for --skip.
     */
    public function name(): string;

    /**
     * @return list<GeneratedFile>
     */
    public function generate(ResourceBlueprint $blueprint): array;
}

<?php

declare(strict_types=1);

namespace Tlenoble\CoreBundle\Maker;

final readonly class GeneratedFile
{
    /**
     * @param string $path    relative to the project directory
     * @param bool   $replace true for files the generator merges into (translations), false for new ones
     */
    public function __construct(
        public string $path,
        public string $content,
        public bool $replace = false,
    ) {
    }
}

<?php

declare(strict_types=1);

namespace Tlenoble\CoreBundle\Maker\Generator;

use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Yaml\Yaml;
use Tlenoble\CoreBundle\Maker\GeneratedFile;
use Tlenoble\CoreBundle\Maker\ResourceBlueprint;
use Tlenoble\CoreBundle\Maker\ResourceFileGeneratorInterface;

/**
 * Labels of the resource and its fields in translations/resources.<locale>.yaml, one file per
 * enabled locale. Existing keys are kept: a label already translated is never overwritten.
 */
final readonly class TranslationGenerator implements ResourceFileGeneratorInterface
{
    /**
     * @param list<string> $locales
     */
    public function __construct(
        #[Autowire(param: 'kernel.project_dir')]
        private string $projectDir,
        #[Autowire(param: 'kernel.enabled_locales')]
        private array $locales,
    ) {
    }

    public function name(): string
    {
        return 'translations';
    }

    public function generate(ResourceBlueprint $blueprint): array
    {
        $labels = ['label' => $blueprint->label(), 'field' => []];
        foreach ($blueprint->fields as $field) {
            $labels['field'][str_replace('.', '_', $field->path())] = $field->label();
        }

        $files = [];
        foreach ([] === $this->locales ? ['en'] : $this->locales as $locale) {
            $path = 'translations/resources.' . $locale . '.yaml';
            $existing = is_file($this->projectDir . '/' . $path) ? Yaml::parseFile($this->projectDir . '/' . $path) : [];
            $existing = \is_array($existing) ? $existing : [];

            $resources = \is_array($existing['resource'] ?? null) ? $existing['resource'] : [];
            $current = \is_array($resources[$blueprint->name()] ?? null) ? $resources[$blueprint->name()] : [];
            $resources[$blueprint->name()] = array_replace_recursive($labels, $current);
            $existing['resource'] = $resources;

            $files[] = new GeneratedFile($path, Yaml::dump($existing, 4, 4), replace: true);
        }

        return $files;
    }
}

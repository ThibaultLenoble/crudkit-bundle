<?php

declare(strict_types=1);

namespace Tlenoble\CoreBundle\Maker;

/**
 * Renders the PHP skeletons of the generated files. An application overrides one by copying it
 * to templates/bundles/TlenobleCoreBundle/maker/<name>.tpl.php.
 */
final readonly class SkeletonRenderer
{
    public function __construct(
        private string $projectDir,
    ) {
    }

    /**
     * @param array<string, mixed> $variables available as $v in the skeleton
     */
    public function render(string $name, array $variables): string
    {
        if (1 !== preg_match('/^[a-z][a-z_]*$/', $name)) {
            throw new \InvalidArgumentException(\sprintf('Invalid skeleton name "%s".', $name));
        }

        $override = $this->projectDir . '/templates/bundles/TlenobleCoreBundle/maker/' . $name . '.tpl.php';
        $file = is_file($override) ? $override : \dirname(__DIR__, 2) . '/skeleton/' . $name . '.tpl.php';
        if (!is_file($file)) {
            throw new \LogicException(\sprintf('No skeleton "%s".', $name));
        }

        $render = static function (string $file, array $v): string {
            ob_start();
            try {
                include $file;
            } finally {
                $output = ob_get_clean();
            }

            return \is_string($output) ? $output : '';
        };

        return $render($file, $variables);
    }
}

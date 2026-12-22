<?php

declare(strict_types=1);

namespace Tlenoble\CoreBundle\Resource\Filter;

use Tlenoble\CoreBundle\Resource\Field;

/**
 * A filter of a list: the field it applies to, its type (a FilterTypeInterface service) and
 * the options the type needs (an enum class, the target of an association...).
 */
final readonly class FilterField
{
    public const string TYPE_PATTERN = '/^[a-z][a-z0-9_]{0,49}$/';

    /**
     * @param array<string, scalar|null> $options
     */
    public function __construct(
        public string $path,
        public string $type,
        public ?string $label = null,
        public array $options = [],
    ) {
        new Field($path);
        if (1 !== preg_match(self::TYPE_PATTERN, $type)) {
            throw new \InvalidArgumentException(\sprintf('Invalid filter type "%s".', $type));
        }
    }

    public function option(string $name): ?string
    {
        $value = $this->options[$name] ?? null;

        return null === $value ? null : (string) $value;
    }

    /**
     * Name of its parameters: f[category], f[createdAt][from].
     */
    public function key(): string
    {
        return $this->path;
    }

    /**
     * @return array{path: string, type: string, label: ?string, options: array<string, scalar|null>}
     */
    public function toArray(): array
    {
        return ['path' => $this->path, 'type' => $this->type, 'label' => $this->label, 'options' => $this->options];
    }

    /**
     * @param array{path: string, type: string, label: ?string, options: array<string, scalar|null>} $data
     */
    public static function fromArray(array $data): self
    {
        return new self($data['path'], $data['type'], $data['label'], $data['options']);
    }
}

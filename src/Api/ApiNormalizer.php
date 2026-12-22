<?php

declare(strict_types=1);

namespace Tlenoble\CoreBundle\Api;

use Symfony\Component\PropertyAccess\PropertyAccessorInterface;
use Symfony\Component\Uid\AbstractUid;
use Tlenoble\CoreBundle\Resource\ResourceDefinition;
use Tlenoble\CoreBundle\Resource\ResourcePage;

/**
 * JSON shape of the API: only the fields of the definition, as scalars.
 */
final readonly class ApiNormalizer
{
    public function __construct(
        private PropertyAccessorInterface $propertyAccessor,
    ) {
    }

    /**
     * @return array{items: list<array<string, mixed>>, total: int, page: int, perPage: int, pageCount: int}
     */
    public function page(ResourcePage $page): array
    {
        $items = [];
        foreach ($page->rows as $row) {
            $item = ['id' => $this->value($row['__id'] ?? null)];
            unset($row['__id']);
            foreach ($row as $key => $value) {
                $item[$key] = $this->value($value);
            }
            $items[] = $item;
        }

        return ['items' => $items, 'total' => $page->total, 'page' => $page->page, 'perPage' => $page->perPage, 'pageCount' => $page->pageCount()];
    }

    /**
     * @return array<string, mixed>
     */
    public function item(ResourceDefinition $definition, object $item, string $id): array
    {
        $data = ['id' => $id];
        foreach ($definition->getShowFields() as $field) {
            $data[$field->alias()] = $this->propertyAccessor->isReadable($item, $field->path)
                ? $this->value($this->propertyAccessor->getValue($item, $field->path))
                : null;
        }

        return $data;
    }

    public function value(mixed $value): mixed
    {
        return match (true) {
            null === $value, \is_scalar($value) => $value,
            $value instanceof \DateTimeInterface => $value->format(\DATE_ATOM),
            $value instanceof AbstractUid => $value->toRfc4122(),
            $value instanceof \BackedEnum => $value->value,
            $value instanceof \UnitEnum => $value->name,
            $value instanceof \Stringable => (string) $value,
            default => null,
        };
    }
}

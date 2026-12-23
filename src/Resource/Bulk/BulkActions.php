<?php

declare(strict_types=1);

namespace CrudKit\Bundle\Resource\Bulk;

use Symfony\Component\DependencyInjection\Attribute\AutowireLocator;
use Symfony\Component\DependencyInjection\ServiceLocator;

/**
 * The #[AsBulkAction] services, by "<resource>.<name>": only the one run is created.
 */
final readonly class BulkActions
{
    /**
     * @param ServiceLocator<BulkActionInterface> $actions
     */
    public function __construct(
        #[AutowireLocator(BulkActionInterface::TAG, indexAttribute: 'key')]
        private ServiceLocator $actions,
    ) {
    }

    public function get(string $resource, string $name): BulkActionInterface
    {
        $action = $this->actions->get($resource . '.' . $name);
        if (!$action instanceof BulkActionInterface) {
            throw new \LogicException(\sprintf('Bulk action "%s.%s" is not a %s.', $resource, $name, BulkActionInterface::class));
        }

        return $action;
    }
}

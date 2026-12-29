<?php

declare(strict_types=1);

namespace CrudKit\Bundle\Resource;

use CrudKit\Bundle\Routing\Resource\ResourceRouteLoader;
use Doctrine\DBAL\Types\ConversionException;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\Persistence\ManagerRegistry;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;

/**
 * The items a request names, for the back-office and the API: those the user may not read
 * (ItemOwnership) are as unknown as those that do not exist. The voter comes after.
 */
final class ItemFinder
{
    public function __construct(
        private readonly ManagerRegistry $doctrine,
        private readonly ItemOwnership $ownership,
    ) {
    }

    public function find(ResourceDefinition $definition, string $id): ?object
    {
        try {
            $item = $this->entityManager($definition)->find($definition->getEntityClass(), $id);
        } catch (ConversionException) {
            return null;
        }

        return null !== $item && $this->ownership->canRead($item) ? $item : null;
    }

    /**
     * Items of a bulk action, in one query. Unknown identifiers are left out (deleted meanwhile).
     *
     * @param array<mixed> $ids
     *
     * @return list<object>
     *
     * @throws BadRequestHttpException for more than a page of identifiers or a malformed one
     */
    public function findMany(ResourceDefinition $definition, array $ids): array
    {
        if (\count($ids) > ResourceDefinition::MAX_PER_PAGE) {
            throw new BadRequestHttpException(\sprintf('At most %d items at once.', ResourceDefinition::MAX_PER_PAGE));
        }
        foreach ($ids as $id) {
            if (!\is_string($id) || 1 !== preg_match('/^(?:' . ResourceRouteLoader::ID_REQUIREMENT . ')$/', $id)) {
                throw new BadRequestHttpException('Malformed identifier.');
            }
        }
        if ([] === $ids) {
            return [];
        }

        $entityManager = $this->entityManager($definition);
        $field = $entityManager->getClassMetadata($definition->getEntityClass())->getSingleIdentifierFieldName();
        try {
            $items = $entityManager->getRepository($definition->getEntityClass())->findBy([$field => array_values(array_unique($ids))]);
        } catch (ConversionException $exception) {
            throw new BadRequestHttpException('Malformed identifier.', previous: $exception);
        }

        return array_values(array_filter($items, $this->ownership->canRead(...)));
    }

    private function entityManager(ResourceDefinition $definition): EntityManagerInterface
    {
        $entityManager = $this->doctrine->getManagerForClass($definition->getEntityClass());
        if (!$entityManager instanceof EntityManagerInterface) {
            throw new \LogicException(\sprintf('%s is not a Doctrine ORM entity.', $definition->getEntityClass()));
        }

        return $entityManager;
    }
}

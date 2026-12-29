<?php

declare(strict_types=1);

namespace CrudKit\Bundle\Form\Resource;

use CrudKit\Bundle\Resource\ItemOwnership;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\QueryBuilder;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\AbstractTypeExtension;
use Symfony\Component\OptionsResolver\Options;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * An EntityType on an entity with an #[Owner] offers, and accepts, only the items the user may read.
 */
final class OwnedEntityExtension extends AbstractTypeExtension
{
    public function __construct(
        private readonly ItemOwnership $ownership,
    ) {
    }

    public static function getExtendedTypes(): iterable
    {
        return [EntityType::class];
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        // After the one of EntityType, which calls the closure of the application
        $resolver->addNormalizer('query_builder', function (Options $options, mixed $builder): mixed {
            $class = $options['class'];
            if (!\is_string($class) || !class_exists($class) || !$this->ownership->isOwned($class)) {
                return $builder;
            }
            if (null === $builder) {
                $entityManager = $options['em'];
                if (!$entityManager instanceof EntityManagerInterface) {
                    throw new \LogicException(\sprintf('%s is not a Doctrine ORM entity.', $class));
                }
                $builder = $entityManager->createQueryBuilder()->select('e')->from($class, 'e');
            }
            if (!$builder instanceof QueryBuilder) {
                throw new \LogicException(\sprintf('The query of a field on %s cannot be limited to its owner.', $class));
            }
            // The application may keep its builder and use it again
            $builder = clone $builder;
            $this->ownership->restrict($builder, $builder->getRootAliases()[0] ?? 'e', $class);

            return $builder;
        });
    }
}

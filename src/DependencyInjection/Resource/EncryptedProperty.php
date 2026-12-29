<?php

declare(strict_types=1);

namespace CrudKit\Bundle\DependencyInjection\Resource;

use CrudKit\Bundle\Entity\User\AbstractUser;
use CrudKit\Bundle\Validator\Vault\Sealed;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\KeyManagement\Bridge\DoctrineOrm\Attribute\Encrypted;

/**
 * Properties the database only holds encrypted: #[Encrypted] and #[Sealed] ones, and those of the users with
 * crud_kit.encryption (EncryptedUserListener).
 */
final class EncryptedProperty
{
    public static function is(\ReflectionProperty $property, ContainerBuilder $container): bool
    {
        if ([] !== $property->getAttributes(Encrypted::class) || [] !== $property->getAttributes(Sealed::class)) {
            return true;
        }

        return AbstractUser::class === $property->getDeclaringClass()->getName()
            && \in_array($property->getName(), ['email', 'totpSecret'], true)
            && $container->hasParameter('crud_kit.encryption.enabled')
            && true === $container->getParameter('crud_kit.encryption.enabled');
    }

    /**
     * The same, for a path of a list: "name", or "category.name" through an association.
     *
     * @param \ReflectionClass<*> $entity
     */
    public static function isPath(string $path, \ReflectionClass $entity, ContainerBuilder $container): bool
    {
        $names = explode('.', $path);
        $last = array_pop($names);
        foreach ($names as $name) {
            $property = self::find($name, $entity);
            $target = $property instanceof \ReflectionProperty ? ListAttributeReader::associationClass($property) : null;
            if (!$target instanceof \ReflectionClass) {
                return false;
            }
            $entity = $target;
        }
        $property = self::find($last, $entity);

        return $property instanceof \ReflectionProperty && self::is($property, $container);
    }

    /**
     * @param \ReflectionClass<*> $entity
     */
    private static function find(string $name, \ReflectionClass $entity): ?\ReflectionProperty
    {
        // An association to AbstractUser ends in the class of the application
        return array_find(ListAttributeReader::properties($entity), static fn (\ReflectionProperty $property): bool => $property->getName() === $name);
    }
}

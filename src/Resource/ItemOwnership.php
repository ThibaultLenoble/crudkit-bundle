<?php

declare(strict_types=1);

namespace CrudKit\Bundle\Resource;

use CrudKit\Bundle\Entity\User\AbstractUser;
use CrudKit\Bundle\Vault\VaultManager;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\QueryBuilder;
use Doctrine\Persistence\ManagerRegistry;
use Symfony\Bridge\Doctrine\Types\UuidType;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;
use Symfony\Component\Security\Core\Authentication\Token\SwitchUserToken;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;
use Symfony\Contracts\Service\ResetInterface;

/**
 * Who reads and changes the items of the entities with an #[Owner]: their owner, and in reading
 * only the people they let read their vault. The other entities are left to the roles. Without a
 * user, nothing is readable.
 *
 * Every query of the core on items goes through restrict(). Use it in yours.
 */
final class ItemOwnership implements ResetInterface
{
    /** @var array<string, non-empty-array<string, true>> token => ids of the people whose items it reads, itself first */
    private array $readable = [];

    /**
     * @param array<class-string, string> $owned entity class => property of its owner, from ResourcePass
     */
    public function __construct(
        private readonly TokenStorageInterface $tokenStorage,
        private readonly ManagerRegistry $doctrine,
        private readonly VaultManager $vaults,
        #[Autowire(param: 'crud_kit.vault.enabled')]
        private readonly bool $vaultEnabled,
        private readonly array $owned = [],
    ) {
    }

    /**
     * @param class-string $class
     */
    public function isOwned(string $class): bool
    {
        return null !== $this->property($class);
    }

    /**
     * Keeps the items the user may read. Nothing to do for an entity without an owner.
     *
     * @param class-string $class entity of the alias
     */
    public function restrict(QueryBuilder $builder, string $alias, string $class): void
    {
        $property = $this->property($class);
        if (null === $property) {
            return;
        }
        $token = $this->tokenStorage->getToken();
        if (!$token?->getUser() instanceof AbstractUser) {
            $builder->andWhere('1 = 0');

            return;
        }

        $conditions = [];
        foreach (array_keys($this->readable($token, $token->getUser())) as $index => $id) {
            $parameter = 'core_owner_' . $alias . '_' . $index;
            $conditions[] = $alias . '.' . $property . ' = :' . $parameter;
            $builder->setParameter($parameter, $id, UuidType::NAME);
        }
        $builder->andWhere('(' . implode(' OR ', $conditions) . ')');
    }

    /**
     * DQL telling apart, in a query under restrict(), the items of the user (1) from those they only
     * read (0). Null when all are theirs.
     *
     * @param class-string $class
     */
    public function mineExpression(string $alias, string $class): ?string
    {
        $property = $this->property($class);
        $token = $this->tokenStorage->getToken();
        $user = $token?->getUser();
        if (null === $property || !$token instanceof TokenInterface || !$user instanceof AbstractUser || 1 === \count($this->readable($token, $user))) {
            return null;
        }

        return \sprintf('CASE WHEN %1$s.%2$s = :core_owner_%1$s_0 THEN 1 ELSE 0 END', $alias, $property);
    }

    public function canRead(object $item, ?TokenInterface $token = null): bool
    {
        if (!$this->isOwned($item::class)) {
            return true;
        }
        $token ??= $this->tokenStorage->getToken();
        $user = $token?->getUser();
        $owner = $this->owner($item);

        return $token instanceof TokenInterface && $user instanceof AbstractUser && $owner instanceof AbstractUser
            && isset($this->readable($token, $user)[$owner->getId()->toRfc4122()]);
    }

    public function canChange(object $item, ?TokenInterface $token = null): bool
    {
        if (!$this->isOwned($item::class)) {
            return true;
        }
        $user = ($token ?? $this->tokenStorage->getToken())?->getUser();

        return $user instanceof AbstractUser && true === $this->owner($item)?->getId()->equals($user->getId());
    }

    /**
     * Gives a new item to the user. An owner already set by the application is kept.
     */
    public function assign(object $item): void
    {
        $property = $this->property($item::class);
        if (null === $property || $this->owner($item) instanceof AbstractUser) {
            return;
        }
        $user = $this->tokenStorage->getToken()?->getUser();
        if (!$user instanceof AbstractUser) {
            throw new AccessDeniedException('An item with an owner is created by a user.');
        }
        $entityManager = $this->entityManager($item::class);
        $entityManager->getClassMetadata($item::class)->setFieldValue($item, $property, $entityManager->getReference($user::class, $user->getId()));
    }

    public function reset(): void
    {
        $this->readable = [];
    }

    private function owner(object $item): ?AbstractUser
    {
        $property = $this->property($item::class);
        $owner = null === $property ? null : $this->entityManager($item::class)->getClassMetadata($item::class)->getFieldValue($item, $property);

        return $owner instanceof AbstractUser ? $owner : null;
    }

    /**
     * @return non-empty-array<string, true>
     */
    private function readable(TokenInterface $token, AbstractUser $user): array
    {
        $id = $user->getId()->toRfc4122();
        // They were allowed to this person, not to someone using their account
        $mandates = $this->vaultEnabled && !$token instanceof SwitchUserToken;
        $key = $id . ($mandates ? '' : '-alone');
        if (!isset($this->readable[$key])) {
            $readable = [$id => true];
            foreach ($mandates ? $this->vaults->owners($user) : [] as $reader) {
                $readable[$reader->getOwner()->getId()->toRfc4122()] = true;
            }
            $this->readable[$key] = $readable;
        }

        return $this->readable[$key];
    }

    /**
     * @param class-string $class
     */
    private function property(string $class): ?string
    {
        // A child entity or a proxy belongs to the owner declared on its parent
        return $this->owned[$class] ?? array_find($this->owned, static fn (string $property, string $owned): bool => is_a($class, $owned, true));
    }

    /**
     * @param class-string $class
     */
    private function entityManager(string $class): EntityManagerInterface
    {
        $entityManager = $this->doctrine->getManagerForClass($class);
        if (!$entityManager instanceof EntityManagerInterface) {
            throw new \LogicException(\sprintf('%s is not a Doctrine ORM entity.', $class));
        }

        return $entityManager;
    }
}

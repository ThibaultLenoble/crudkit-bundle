<?php

declare(strict_types=1);

namespace CrudKit\Bundle\Api;

use CrudKit\Bundle\Entity\Api\ApiToken;
use CrudKit\Bundle\Entity\User\AbstractUser;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;
use Symfony\Bridge\Doctrine\Types\UuidType;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Uid\Uuid;

final class ApiTokenManager
{
    public const string PREFIX = 'core_';
    private const int IMPERSONATION_LIFETIME = 3600;
    private const string TOKEN_PATTERN = '/^core_[A-Za-z0-9_-]{43}$/';

    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly ClockInterface $clock,
        #[Autowire(param: 'crud_kit.api.auth.token_lifetime')]
        private readonly int $loginLifetime,
    ) {
    }

    /**
     * @return array{ApiToken, string} the stored token and its plain value, to show once
     */
    public function create(AbstractUser $user, string $name, ?\DateTimeImmutable $expiresAt = null, bool $login = false, ?AbstractUser $impersonator = null): array
    {
        // A recognisable prefix lets secret scanners spot leaked tokens
        $plain = self::PREFIX . rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');
        $token = new ApiToken($user, mb_substr($name, 0, 100), self::hash($plain), $expiresAt, $login, $impersonator);

        $this->entityManager->persist($token);
        $this->entityManager->flush();

        return [$token, $plain];
    }

    /**
     * Token of a login: as a session, it ends with a change of password (UserManager).
     *
     * @return array{ApiToken, string} the stored token and its plain value
     */
    public function createLogin(AbstractUser $user, string $name): array
    {
        // Nothing else removes the tokens that expired
        $this->entityManager->createQuery('DELETE ' . ApiToken::class . ' t WHERE t.user = :user AND t.login = true AND t.expiresAt < :now')
            ->setParameter('user', $user->getId(), UuidType::NAME)
            ->setParameter('now', $this->clock->now(), Types::DATETIME_IMMUTABLE)
            ->execute();

        return $this->create($user, $name, $this->clock->now()->modify(\sprintf('+%d seconds', $this->loginLifetime)), true);
    }

    /**
     * Token for someone to use the account of the user: short, and checked on each call
     * (ImpersonationManager::isAllowed()).
     *
     * @return array{ApiToken, string} the stored token and its plain value
     */
    public function createImpersonation(AbstractUser $user, AbstractUser $impersonator): array
    {
        return $this->create($user, 'Impersonation', $this->clock->now()->modify('+' . self::IMPERSONATION_LIFETIME . ' seconds'), true, $impersonator);
    }

    /**
     * Ends the logins of the user through the API, but the current one.
     */
    public function revokeLogins(AbstractUser $user, ?ApiToken $current = null): void
    {
        $repository = $this->entityManager->getRepository(ApiToken::class);
        // Those opened in the account of someone else too
        foreach ([...$repository->findBy(['user' => $user, 'login' => true]), ...$repository->findBy(['impersonator' => $user])] as $token) {
            if ($token !== $current) {
                $this->entityManager->remove($token);
            }
        }
        $this->entityManager->flush();
    }

    public function find(#[\SensitiveParameter] string $plain): ?ApiToken
    {
        if (1 !== preg_match(self::TOKEN_PATTERN, $plain)) {
            return null;
        }

        $token = $this->entityManager->getRepository(ApiToken::class)->findOneBy(['tokenHash' => self::hash($plain)]);

        return $token instanceof ApiToken && $token->isValid($this->clock->now()) ? $token : null;
    }

    /**
     * @return list<ApiToken> tokens of the user, newest first
     */
    public function forUser(AbstractUser $user): array
    {
        return array_values($this->entityManager->getRepository(ApiToken::class)->findBy(['user' => $user], ['createdAt' => 'DESC']));
    }

    /**
     * A token of the user, null for an unknown one or a token of someone else.
     */
    public function findOwned(AbstractUser $user, string $id): ?ApiToken
    {
        if (!Uuid::isValid($id)) {
            return null;
        }
        $token = $this->entityManager->find(ApiToken::class, $id);

        return $token instanceof ApiToken && $token->getUser()->getId()->equals($user->getId()) ? $token : null;
    }

    public function revoke(ApiToken $token): void
    {
        $this->entityManager->remove($token);
        $this->entityManager->flush();
    }

    private static function hash(string $plain): string
    {
        return hash('sha256', $plain);
    }
}

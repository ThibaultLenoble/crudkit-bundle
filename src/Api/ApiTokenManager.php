<?php

declare(strict_types=1);

namespace CrudKit\Bundle\Api;

use CrudKit\Bundle\Entity\Api\ApiToken;
use CrudKit\Bundle\Entity\User\AbstractUser;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;
use Symfony\Component\Uid\Uuid;

final class ApiTokenManager
{
    public const string PREFIX = 'core_';
    private const string TOKEN_PATTERN = '/^core_[A-Za-z0-9_-]{43}$/';

    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly ClockInterface $clock,
    ) {
    }

    /**
     * @return array{ApiToken, string} the stored token and its plain value, to show once
     */
    public function create(AbstractUser $user, string $name, ?\DateTimeImmutable $expiresAt = null): array
    {
        // A recognisable prefix lets secret scanners spot leaked tokens
        $plain = self::PREFIX . rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');
        $token = new ApiToken($user, mb_substr($name, 0, 100), self::hash($plain), $expiresAt);

        $this->entityManager->persist($token);
        $this->entityManager->flush();

        return [$token, $plain];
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

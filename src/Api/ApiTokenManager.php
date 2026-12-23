<?php

declare(strict_types=1);

namespace Tlenoble\CoreBundle\Api;

use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;
use Tlenoble\CoreBundle\Entity\Api\ApiToken;
use Tlenoble\CoreBundle\Entity\User\AbstractUser;

final readonly class ApiTokenManager
{
    public const string PREFIX = 'core_';
    private const string TOKEN_PATTERN = '/^core_[A-Za-z0-9_-]{43}$/';

    public function __construct(
        private EntityManagerInterface $entityManager,
        private ClockInterface $clock,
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

    private static function hash(string $plain): string
    {
        return hash('sha256', $plain);
    }
}

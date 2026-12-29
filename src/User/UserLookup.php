<?php

declare(strict_types=1);

namespace CrudKit\Bundle\User;

use CrudKit\Bundle\Entity\User\AbstractUser;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Finds a user by e-mail address, encrypted or not (crud_kit.encryption). Use it rather than
 * findOneBy(['email' => ...]), which finds nothing in an encrypted column.
 */
final class UserLookup
{
    /**
     * @param class-string<AbstractUser> $userClass
     */
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly EmailIndex $index,
        #[Autowire(param: 'crud_kit.user_class')]
        private readonly string $userClass,
    ) {
    }

    public function byEmail(#[\SensitiveParameter] string $email): ?AbstractUser
    {
        $criteria = $this->index->isEnabled() ? ['emailIndex' => $this->index->of($email)] : ['email' => $this->key($email)];

        // @phpstan-ignore doctrine.findOneByArgument (EncryptedUserListener maps emailIndex when the option is on)
        return $this->entityManager->getRepository($this->userClass)->findOneBy($criteria);
    }

    /**
     * What stands for an address anyone may type, in a rate limiter for instance: its keyed hash
     * when addresses are encrypted, so that no cache holds them.
     */
    public function key(#[\SensitiveParameter] string $email): string
    {
        return $this->index->isEnabled() ? $this->index->of($email) : mb_strtolower(trim($email));
    }
}

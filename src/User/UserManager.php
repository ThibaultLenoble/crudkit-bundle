<?php

declare(strict_types=1);

namespace CrudKit\Bundle\User;

use CrudKit\Bundle\Entity\Api\ApiToken;
use CrudKit\Bundle\Entity\User\AbstractUser;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Component\Validator\Constraint;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\Validator\ConstraintViolationListInterface;
use Symfony\Component\Validator\Validator\ValidatorInterface;

/**
 * Creates users and changes passwords: the only place a plain password is handled.
 */
class UserManager
{
    /**
     * @param class-string<AbstractUser> $userClass
     */
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly UserPasswordHasherInterface $passwordHasher,
        private readonly ValidatorInterface $validator,
        private readonly string $userClass,
    ) {
    }

    /**
     * @param list<string> $roles
     *
     * @throws InvalidUserException
     */
    public function create(string $email, #[\SensitiveParameter] string $plainPassword, array $roles = [], ?string $locale = null): AbstractUser
    {
        $user = new $this->userClass();
        $user->setEmail($email)->setRoles($roles)->setLocale($locale);

        $this->assertValid($this->validator->validate($user));
        $this->setPassword($user, $plainPassword);

        $this->entityManager->persist($user);
        $this->entityManager->flush();

        return $user;
    }

    /**
     * A new user without a usable password, checked but not saved: an invitation lets the
     * person choose the password (UserInvitation).
     *
     * @param list<string> $roles
     *
     * @throws InvalidUserException
     */
    public function prepare(string $email, array $roles = [], ?string $locale = null): AbstractUser
    {
        $user = new $this->userClass();
        $user->setEmail($email)->setRoles($roles)->setLocale($locale);
        $this->assertValid($this->validator->validate($user));

        return $user;
    }

    /**
     * @throws InvalidUserException
     */
    public function changePassword(AbstractUser $user, #[\SensitiveParameter] string $plainPassword): void
    {
        $this->setPassword($user, $plainPassword);
        // A pending reset link must not work once the password changed
        $user->clearPasswordReset();
        // Sessions end by themselves (AbstractUser::isEqualTo()), the logins through the API here
        $tokens = $this->entityManager->getRepository(ApiToken::class);
        foreach ([...$tokens->findBy(['user' => $user, 'login' => true]), ...$tokens->findBy(['impersonator' => $user])] as $token) {
            $this->entityManager->remove($token);
        }
        $this->entityManager->flush();
    }

    /**
     * @throws InvalidUserException
     */
    private function setPassword(AbstractUser $user, #[\SensitiveParameter] string $plainPassword): void
    {
        $this->assertValid($this->validator->validate($plainPassword, self::passwordConstraints()));
        $user->setPassword($this->passwordHasher->hashPassword($user, $plainPassword));
    }

    /**
     * Rules of every password set through the core: long, strong for its length, and not in a
     * known data breach (Have I Been Pwned, by k-anonymity: only the first 5 characters of its
     * SHA-1 leave the server; off with framework.validation.not_compromised_password.enabled).
     * The 4096 limit keeps hashing cheap against very long inputs (denial of service).
     *
     * @return list<Constraint>
     */
    public static function passwordConstraints(): array
    {
        return [
            new Assert\NotBlank(),
            new Assert\Length(min: 12, max: 4096),
            new Assert\PasswordStrength(minScore: Assert\PasswordStrength::STRENGTH_MEDIUM),
            new Assert\NotCompromisedPassword(),
        ];
    }

    /**
     * @throws InvalidUserException
     */
    private function assertValid(ConstraintViolationListInterface $violations): void
    {
        if (\count($violations) > 0) {
            throw new InvalidUserException($violations);
        }
    }
}

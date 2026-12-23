<?php

declare(strict_types=1);

namespace Tlenoble\CoreBundle\User;

use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Component\Validator\Constraint;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\Validator\ConstraintViolationListInterface;
use Symfony\Component\Validator\Validator\ValidatorInterface;
use Tlenoble\CoreBundle\Entity\User\AbstractUser;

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
     * @throws InvalidUserException
     */
    public function changePassword(AbstractUser $user, #[\SensitiveParameter] string $plainPassword): void
    {
        $this->setPassword($user, $plainPassword);
        // A pending reset link must not work once the password changed
        $user->clearPasswordReset();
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
     * Rules of every password set through the core: long, and strong for its length.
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

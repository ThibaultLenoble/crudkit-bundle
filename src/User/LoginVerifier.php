<?php

declare(strict_types=1);

namespace CrudKit\Bundle\User;

use CrudKit\Bundle\Audit\AuditAction;
use CrudKit\Bundle\Audit\AuditLogger;
use CrudKit\Bundle\Audit\AuditRecord;
use CrudKit\Bundle\Entity\User\AbstractUser;
use CrudKit\Bundle\Security\Http\ClientIp;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\DependencyInjection\Attribute\Target;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;

/**
 * Checks the credentials of a login through the API, by the rules of the login form: password,
 * code of an account with two-factor authentication, or both (crud_kit.two_factor.require_password).
 */
final class LoginVerifier
{
    /**
     * @param class-string<AbstractUser> $userClass
     */
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly UserPasswordHasherInterface $passwordHasher,
        private readonly TwoFactorManager $twoFactor,
        private readonly UserLookup $lookup,
        private readonly AuditLogger $logger,
        #[Target('crud_kit_login.limiter')]
        private readonly RateLimiterFactoryInterface $limiter,
        #[Target('crud_kit_login_ip.limiter')]
        private readonly RateLimiterFactoryInterface $ipLimiter,
        #[Autowire(param: 'crud_kit.user_class')]
        private readonly string $userClass,
    ) {
    }

    /**
     * @throws LoginException
     */
    public function verify(string $email, #[\SensitiveParameter] string $password, #[\SensitiveParameter] string $code, string $ip): AbstractUser
    {
        $ip = ClientIp::network($ip);
        $limiter = $this->limiter->create($this->lookup->key($email) . '-' . $ip);
        if (!$this->ipLimiter->create($ip)->consume()->isAccepted() || !$limiter->consume()->isAccepted()) {
            throw new LoginException(LoginException::THROTTLED);
        }

        $user = $this->lookup->byEmail($email);
        $user = $user instanceof AbstractUser && $user->isEnabled() ? $user : null;

        try {
            '' !== $password ? $this->checkPassword($user, $password, $code) : $this->checkCode($user, $code);
        } catch (LoginException $exception) {
            // A missing code is a step of the login, not a failure
            if (LoginException::CODE_REQUIRED !== $exception->reason) {
                $this->logger->log(new AuditRecord(AuditAction::LoginFailure, actor: mb_strtolower(trim($email))));
            }

            throw $exception;
        }
        if (!$user instanceof AbstractUser) {
            throw new LoginException(LoginException::INVALID);
        }

        $limiter->reset();
        $this->logger->log(new AuditRecord(AuditAction::Login, actor: $user));

        return $user;
    }

    private function checkPassword(?AbstractUser $user, #[\SensitiveParameter] string $password, #[\SensitiveParameter] string $code): void
    {
        if (!$user instanceof AbstractUser) {
            $this->spendTheTimeOfAHash($password);

            throw new LoginException(LoginException::INVALID);
        }
        if (!$this->passwordHasher->isPasswordValid($user, $password)) {
            throw new LoginException(LoginException::INVALID);
        }

        // Even with crud_kit.two_factor turned off since: never less than what the user chose
        if ($user->isTotpAuthenticationEnabled()) {
            if ('' === $code) {
                throw new LoginException(LoginException::CODE_REQUIRED);
            }
            $valid = $this->twoFactor->verifySecondStep($user, $code);
            if (true !== $valid) {
                throw new LoginException(null === $valid ? LoginException::THROTTLED : LoginException::INVALID);
            }
        }

        if ($this->passwordHasher->needsRehash($user)) {
            $user->setPassword($this->passwordHasher->hashPassword($user, $password));
            $this->entityManager->flush();
        }
    }

    private function checkCode(?AbstractUser $user, #[\SensitiveParameter] string $code): void
    {
        if (!$user instanceof AbstractUser || !$this->twoFactor->verifyAlone($user, $code)) {
            throw new LoginException(LoginException::INVALID);
        }
    }

    /**
     * An unknown address must not answer faster than a wrong password.
     */
    private function spendTheTimeOfAHash(#[\SensitiveParameter] string $password): void
    {
        $this->passwordHasher->hashPassword(new $this->userClass(), substr($password, 0, 4096));
    }
}

<?php

declare(strict_types=1);

namespace CrudKit\Bundle\Controller\Api;

use CrudKit\Bundle\Api\ApiTokenManager;
use CrudKit\Bundle\Entity\Api\ApiToken;
use CrudKit\Bundle\Entity\User\AbstractUser;
use CrudKit\Bundle\User\ImpersonationManager;
use CrudKit\Bundle\User\InvalidUserException;
use CrudKit\Bundle\User\TwoFactorManager;
use CrudKit\Bundle\User\UserManager;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Cache\CacheItemPoolInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\DependencyInjection\Attribute\Target;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\TooManyRequestsHttpException;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;
use Symfony\Component\Security\Core\Authentication\Token\SwitchUserToken;
use Symfony\Component\Security\Http\AccessToken\HeaderAccessTokenExtractor;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * The account of the caller through the API (crud_kit.api.auth). Open to every account, without
 * the API role. What opens or closes the account (password, two-factor authentication, sessions)
 * needs the token of a login: a personal token, often left on a server, is refused.
 */
#[Route('/account', name: 'core_api_account', defaults: ['_core_api' => '', '_format' => 'json'])]
final class ApiAccountController extends AbstractApiController
{
    private const int PENDING_SECRET_LIFETIME = 600;

    /**
     * @param list<string> $enabledLocales
     */
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly ApiTokenManager $tokens,
        private readonly UserManager $users,
        private readonly TwoFactorManager $twoFactor,
        private readonly UserPasswordHasherInterface $passwordHasher,
        private readonly TranslatorInterface $translator,
        #[Target('crud_kit_login.limiter')]
        private readonly RateLimiterFactoryInterface $passwordLimiter,
        #[Target('crud_kit_two_factor.limiter')]
        private readonly RateLimiterFactoryInterface $codeLimiter,
        #[Autowire(service: 'cache.app')]
        private readonly CacheItemPoolInterface $cache,
        #[Autowire(param: 'kernel.enabled_locales')]
        private readonly array $enabledLocales,
    ) {
    }

    #[Route('', name: '', methods: ['GET'])]
    public function show(): JsonResponse
    {
        return $this->account($this->user());
    }

    /**
     * {locale}: null follows the application default.
     */
    #[Route('', name: '_edit', methods: ['PATCH'])]
    public function edit(Request $request): JsonResponse
    {
        $user = $this->user();
        $data = self::payload($request);
        if (($unexpected = self::unexpected($data, 'locale')) instanceof JsonResponse) {
            return $unexpected;
        }
        if (\array_key_exists('locale', $data)) {
            $locale = null === $data['locale'] ? null : self::text($data, 'locale');
            $locales = [] !== $this->enabledLocales ? $this->enabledLocales : [$request->getDefaultLocale()];
            if (null !== $locale && !\in_array($locale, $locales, true)) {
                return self::violation('locale', 'One of: ' . implode(', ', $locales) . '.');
            }
            $user->setLocale($locale);
            $this->entityManager->flush();
        }

        return $this->account($user);
    }

    /**
     * {current, password}: ends every login, this one too, and gives a new token.
     */
    #[Route('/password', name: '_password', methods: ['POST'])]
    public function password(Request $request): JsonResponse
    {
        $user = $this->user();
        $name = $this->loginToken($request)->getName();
        $data = self::payload($request);
        if (!$this->isPasswordValid($user, self::text($data, 'current'))) {
            return $this->wrongPassword('current');
        }

        try {
            $this->users->changePassword($user, self::text($data, 'password'));
        } catch (InvalidUserException $exception) {
            return self::invalidUser($exception, 'password');
        }
        [$token, $plain] = $this->tokens->createLogin($user, $name);

        return $this->json(['token' => $plain, 'expires_at' => $token->getExpiresAt()?->format(\DATE_ATOM)]);
    }

    #[Route('/logout', name: '_logout', methods: ['POST'])]
    public function logout(Request $request, ImpersonationManager $impersonation, TokenStorageInterface $tokenStorage): Response
    {
        $this->user();
        $token = $tokenStorage->getToken();
        if ($token instanceof SwitchUserToken) {
            $impersonation->stop($token);
        }
        $this->tokens->revoke($this->loginToken($request));

        return new Response(status: Response::HTTP_NO_CONTENT);
    }

    /**
     * Ends the other logins: those of the API and the sessions of the back-office.
     */
    #[Route('/sessions/close-others', name: '_sessions_close', methods: ['POST'])]
    public function closeOtherSessions(Request $request): Response
    {
        $this->closeOthers($this->user(), $this->loginToken($request));

        return new Response(status: Response::HTTP_NO_CONTENT);
    }

    #[Route('/tokens', name: '_tokens', methods: ['GET'])]
    public function tokens(): JsonResponse
    {
        return $this->json(['items' => array_map(static fn (ApiToken $token): array => [
            'id' => $token->getId()->toRfc4122(),
            'name' => $token->getName(),
            'login' => $token->isLogin(),
            'impersonation' => $token->getImpersonator() instanceof AbstractUser,
            'created_at' => $token->getCreatedAt()->format(\DATE_ATOM),
            'expires_at' => $token->getExpiresAt()?->format(\DATE_ATOM),
        ], $this->tokens->forUser($this->user()))]);
    }

    /**
     * Revokes one of my tokens: a token of someone else is not found.
     */
    #[Route('/tokens/{id}', name: '_token_revoke', requirements: ['id' => Requirement::UUID], methods: ['DELETE'])]
    public function revokeToken(Request $request, string $id): Response
    {
        $user = $this->user();
        $this->loginToken($request);
        $this->tokens->revoke($this->tokens->findOwned($user, $id) ?? throw $this->createNotFoundException());

        return new Response(status: Response::HTTP_NO_CONTENT);
    }

    /**
     * {password}: a new secret to add to the authentication app, waiting for its first code. The
     * password is asked because a code will then open the account on its own.
     */
    #[Route('/two-factor/start', name: '_two_factor_start', methods: ['POST'])]
    public function startTwoFactor(Request $request): JsonResponse
    {
        $user = $this->twoFactorUser($request);
        if ($user->isTotpAuthenticationEnabled()) {
            throw $this->createNotFoundException();
        }
        if (!$this->isPasswordValid($user, self::text(self::payload($request), 'password'))) {
            return $this->wrongPassword('password');
        }

        $secret = $this->twoFactor->generateSecret();
        $this->cache->save($this->cache->getItem(self::pendingKey($user))->set($secret)->expiresAfter(self::PENDING_SECRET_LIFETIME));
        $uri = $this->twoFactor->provisioningUri($user, $secret);

        return $this->json(['secret' => $secret, 'provisioning_uri' => $uri, 'qr_code' => TwoFactorManager::qrCode($uri)]);
    }

    /**
     * {code}: the first code of the app. Answers with the backup codes, once.
     */
    #[Route('/two-factor/enable', name: '_two_factor_enable', methods: ['POST'])]
    public function enableTwoFactor(Request $request): JsonResponse
    {
        $user = $this->twoFactorUser($request);
        $code = self::text(self::payload($request), 'code');
        $this->countCode($user);
        $secret = $this->cache->getItem(self::pendingKey($user))->get();
        $codes = \is_string($secret) && !$user->isTotpAuthenticationEnabled() ? $this->twoFactor->enable($user, $secret, $code) : null;
        if (null === $codes) {
            return $this->wrongCode();
        }
        $this->cache->deleteItem(self::pendingKey($user));
        $this->closeOthers($user, $this->loginToken($request));

        return $this->json(['backup_codes' => $codes]);
    }

    /**
     * {code}: a code of the app.
     */
    #[Route('/two-factor/disable', name: '_two_factor_disable', methods: ['POST'])]
    public function disableTwoFactor(Request $request): Response
    {
        $user = $this->twoFactorUser($request);
        $code = self::text(self::payload($request), 'code');
        $this->countCode($user);
        if (!$this->twoFactor->disable($user, $code)) {
            return $this->wrongCode();
        }
        $this->closeOthers($user, $this->loginToken($request));

        return new Response(status: Response::HTTP_NO_CONTENT);
    }

    private function account(AbstractUser $user): JsonResponse
    {
        return $this->json([
            'id' => $user->getId()->toRfc4122(),
            'email' => $user->getEmail(),
            'locale' => $user->getLocale(),
            'roles' => $user->getRoles(),
            'two_factor' => $user->isTotpAuthenticationEnabled(),
            'impersonated' => $this->isGranted('IS_IMPERSONATOR'),
            'backup_codes_left' => $user->countBackupCodes(),
        ]);
    }

    private function user(): AbstractUser
    {
        $this->throttle();
        $user = $this->getUser();

        return $user instanceof AbstractUser ? $user : throw $this->createAccessDeniedException();
    }

    private function twoFactorUser(Request $request): AbstractUser
    {
        $user = $this->user();
        if (!$this->twoFactor->isEnabled()) {
            throw $this->createNotFoundException();
        }
        $this->loginToken($request);

        return $user;
    }

    private function loginToken(Request $request): ApiToken
    {
        $plain = new HeaderAccessTokenExtractor()->extractAccessToken($request);
        $token = null === $plain ? null : $this->tokens->find($plain);

        return $token instanceof ApiToken && $token->isLogin() ? $token : throw $this->createAccessDeniedException('Needs the token of a login.');
    }

    private function closeOthers(AbstractUser $user, ApiToken $current): void
    {
        $user->renewSessionStamp();
        $this->tokens->revokeLogins($user, $current);
    }

    /**
     * A stolen token must not serve to guess the password: as few attempts as at login.
     */
    private function isPasswordValid(AbstractUser $user, #[\SensitiveParameter] string $password): bool
    {
        $limiter = $this->passwordLimiter->create('account-' . $user->getId()->toRfc4122());
        self::assertAccepted($limiter->consume()->isAccepted());
        if (!$this->passwordHasher->isPasswordValid($user, $password)) {
            return false;
        }
        $limiter->reset();

        return true;
    }

    private function countCode(AbstractUser $user): void
    {
        self::assertAccepted($this->codeLimiter->create('account-' . $user->getId()->toRfc4122())->consume()->isAccepted());
    }

    private static function assertAccepted(bool $accepted): void
    {
        if (!$accepted) {
            throw new TooManyRequestsHttpException();
        }
    }

    private function wrongPassword(string $field): JsonResponse
    {
        return self::violation($field, $this->translator->trans('core.api_error.wrong_password', [], 'CrudKit'));
    }

    private function wrongCode(): JsonResponse
    {
        return self::violation('code', $this->translator->trans('core.two_factor.invalid_code', [], 'CrudKit'));
    }

    private static function pendingKey(AbstractUser $user): string
    {
        return 'crud_kit_pending_totp_' . $user->getId()->toRfc4122();
    }
}

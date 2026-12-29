<?php

declare(strict_types=1);

namespace CrudKit\Bundle\Controller\Api;

use CrudKit\Bundle\Api\ApiTokenManager;
use CrudKit\Bundle\Entity\User\AbstractUser;
use CrudKit\Bundle\EventListener\Api\ApiExceptionSubscriber;
use CrudKit\Bundle\User\InvalidUserException;
use CrudKit\Bundle\User\LoginException;
use CrudKit\Bundle\User\LoginVerifier;
use CrudKit\Bundle\User\PasswordResetMailer;
use CrudKit\Bundle\User\PasswordResetManager;
use CrudKit\Bundle\User\UserRegistration;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Login, password reset and registration through the API (crud_kit.api.auth): the only calls open
 * to anonymous clients. None of their answers tells whether an address has an account.
 */
#[Route(defaults: ['_core_api' => '', '_format' => 'json'])]
final class ApiAuthController extends AbstractApiController
{
    /** Of the column: checked before the address is parsed, which costs more the longer it is */
    private const int MAX_EMAIL_LENGTH = 180;

    public function __construct(
        private readonly TranslatorInterface $translator,
        #[Autowire(param: 'crud_kit.password_reset.enabled')]
        private readonly bool $passwordReset,
        #[Autowire(param: 'crud_kit.api.auth.registration')]
        private readonly bool $registration,
    ) {
    }

    /**
     * {email, password}, {email, code} or {email, password, code}: see LoginVerifier.
     */
    #[Route('/login', name: 'core_api_login', methods: ['POST'])]
    public function login(Request $request, LoginVerifier $verifier, ApiTokenManager $tokens): JsonResponse
    {
        $this->throttle();
        $data = self::payload($request);

        try {
            $user = $verifier->verify(self::text($data, 'email'), self::text($data, 'password'), self::text($data, 'code'), (string) $request->getClientIp());
        } catch (LoginException $exception) {
            if (LoginException::THROTTLED === $exception->reason) {
                return ApiExceptionSubscriber::problem(Response::HTTP_TOO_MANY_REQUESTS);
            }

            return ApiExceptionSubscriber::problem(Response::HTTP_UNAUTHORIZED, extra: [
                'detail' => $this->translator->trans('core.api_error.credentials', [], 'CrudKit'),
                'code_required' => LoginException::CODE_REQUIRED === $exception->reason,
            ]);
        }

        // Shown in the list of tokens of the account, where the user recognises the device
        $agent = $request->headers->get('User-Agent') ?? '';
        [$token, $plain] = $tokens->createLogin($user, '' !== $agent ? $agent : 'API');

        return $this->json(['token' => $plain, 'expires_at' => $token->getExpiresAt()?->format(\DATE_ATOM)]);
    }

    #[Route('/password/forgot', name: 'core_api_password_forgot', methods: ['POST'])]
    public function forgot(Request $request, PasswordResetMailer $mailer): Response
    {
        $this->throttle();
        $this->assertEnabled($this->passwordReset);
        $email = self::text(self::payload($request), 'email');
        if (mb_strlen($email) <= self::MAX_EMAIL_LENGTH && $mailer->allows($email, (string) $request->getClientIp())) {
            $mailer->send($email);
        }

        return new Response(status: Response::HTTP_ACCEPTED);
    }

    /**
     * {token, password}: the token of the e-mail (reset, invitation or registration).
     */
    #[Route('/password/reset', name: 'core_api_password_reset', methods: ['POST'])]
    public function reset(Request $request, PasswordResetManager $manager): Response
    {
        $this->throttle();
        $this->assertEnabled($this->passwordReset);
        $data = self::payload($request);
        $user = $manager->findUser(self::text($data, 'token'));
        if (!$user instanceof AbstractUser) {
            return self::violation('token', $this->translator->trans('core.api_error.invalid_link', [], 'CrudKit'));
        }

        try {
            $manager->reset($user, self::text($data, 'password'));
        } catch (InvalidUserException $exception) {
            return self::invalidUser($exception, 'password');
        }

        return new Response(status: Response::HTTP_NO_CONTENT);
    }

    /**
     * {email, locale?}: the password is chosen from the e-mail.
     */
    #[Route('/account/register', name: 'core_api_register', methods: ['POST'])]
    public function register(Request $request, UserRegistration $registration): Response
    {
        $this->throttle();
        $this->assertEnabled($this->registration);
        $data = self::payload($request);
        if (mb_strlen(self::text($data, 'email')) > self::MAX_EMAIL_LENGTH) {
            return self::violation('email', 'This address is too long.');
        }

        try {
            $registration->register(self::text($data, 'email'), self::text($data, 'locale'), (string) $request->getClientIp());
        } catch (InvalidUserException $exception) {
            return self::invalidUser($exception, 'email');
        }

        return new Response(status: Response::HTTP_ACCEPTED);
    }

    private function assertEnabled(bool $enabled): void
    {
        if (!$enabled) {
            throw $this->createNotFoundException();
        }
    }
}

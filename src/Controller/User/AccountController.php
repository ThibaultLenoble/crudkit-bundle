<?php

declare(strict_types=1);

namespace CrudKit\Bundle\Controller\User;

use CrudKit\Bundle\Api\ApiTokenManager;
use CrudKit\Bundle\Entity\User\AbstractUser;
use CrudKit\Bundle\EventListener\User\UserLocaleSubscriber;
use CrudKit\Bundle\Form\User\AccountPreferencesType;
use CrudKit\Bundle\Form\User\ChangePasswordType;
use CrudKit\Bundle\User\IdentityCheck;
use CrudKit\Bundle\User\UserManager;
use CrudKit\Bundle\Vault\VaultManager;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Form\FormError;
use Symfony\Component\Form\FormFactoryInterface;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * The account of the logged-in user: interface language, password, two-factor authentication.
 */
#[Route('/account', name: 'core_account')]
final class AccountController extends AbstractController
{
    /**
     * @param list<string> $enabledLocales
     */
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly UserManager $userManager,
        private readonly ApiTokenManager $tokens,
        private readonly IdentityCheck $identity,
        private readonly TranslatorInterface $translator,
        private readonly FormFactoryInterface $formFactory,
        #[Autowire(param: 'kernel.enabled_locales')]
        private readonly array $enabledLocales,
        #[Autowire(param: 'crud_kit.two_factor.enabled')]
        private readonly bool $twoFactor,
    ) {
    }

    #[Route('', name: '', methods: ['GET', 'POST'])]
    public function __invoke(Request $request): Response
    {
        $user = $this->getUser();
        if (!$user instanceof AbstractUser) {
            throw $this->createAccessDeniedException();
        }

        $locales = [] !== $this->enabledLocales ? $this->enabledLocales : [$request->getDefaultLocale()];
        $preferences = $this->formFactory->createNamed('preferences', AccountPreferencesType::class, ['locale' => $user->getLocale()], ['locales' => $locales]);
        $password = $this->formFactory->createNamed('change_password', ChangePasswordType::class);

        $preferences->handleRequest($request);
        if ($preferences->isSubmitted() && $preferences->isValid()) {
            $locale = $preferences->get('locale')->getData();
            $user->setLocale(\is_string($locale) ? $locale : null);
            $this->entityManager->flush();

            // Applies from the next page, like at login
            if (\is_string($locale)) {
                $request->getSession()->set(UserLocaleSubscriber::SESSION_KEY, $locale);
            } else {
                $request->getSession()->remove(UserLocaleSubscriber::SESSION_KEY);
            }
            $this->addFlash('success', 'core.account.saved');

            return $this->redirectToRoute('core_account', status: Response::HTTP_SEE_OTHER);
        }

        $password->handleRequest($request);
        if ($password->isSubmitted() && 0 === \count($password->getErrors())) {
            $current = $password->get('current')->getData();
            $error = match ($this->identity->password($user, \is_string($current) ? $current : '')) {
                true => null,
                false => 'core.api_error.wrong_password',
                null => 'core.login.error.throttled',
            };
            if (null !== $error) {
                $password->get('current')->addError(new FormError($this->translator->trans($error, [], 'CrudKit')));
            }
        }
        if ($password->isSubmitted() && $password->isValid()) {
            $plain = $password->get('password')->getData();
            if (\is_string($plain)) {
                $this->userManager->changePassword($user, $plain);
                $this->addFlash('success', 'core.account.password_changed');

                return $this->redirectToRoute('core_account', status: Response::HTTP_SEE_OTHER);
            }
        }

        $invalid = ($preferences->isSubmitted() && !$preferences->isValid()) || ($password->isSubmitted() && !$password->isValid());

        return $this->render('@CrudKit/account/index.html.twig', [
            'preferences' => $preferences->createView(),
            'password' => $password->createView(),
            'two_factor' => $this->twoFactor,
            'tokens' => $this->tokens->forUser($user),
        ], new Response(status: $invalid ? Response::HTTP_UNPROCESSABLE_ENTITY : Response::HTTP_OK));
    }

    /**
     * My vault: the page only, everything else happens in the browser (vault.js, VaultController).
     */
    #[Route('/vault', name: '_vault', methods: ['GET'])]
    public function vault(VaultManager $vaults, #[Autowire(param: 'crud_kit.vault.enabled')] bool $enabled): Response
    {
        if (!$enabled) {
            throw $this->createNotFoundException('crud_kit.vault is disabled.');
        }
        $user = $this->currentUser();

        return $this->render('@CrudKit/account/vault.html.twig', [
            'vault' => $vaults->find($user),
            'readers' => $vaults->readers($user),
            'owners' => $vaults->owners($user),
        ]);
    }

    /**
     * Revokes one of my API tokens: a token of someone else is not found.
     */
    #[Route('/tokens/{id}/revoke', name: '_token_revoke', requirements: ['id' => Requirement::UUID], methods: ['POST'])]
    public function revokeToken(Request $request, string $id): RedirectResponse
    {
        $user = $this->currentUser();
        $token = $this->tokens->findOwned($user, $id) ?? throw $this->createNotFoundException();
        if (!$this->isCsrfTokenValid('core-token-revoke-' . $id, $request->getPayload()->getString('_token'))) {
            throw $this->createAccessDeniedException('Invalid CSRF token.');
        }

        $this->tokens->revoke($token);
        $this->addFlash('success', 'core.account.token_revoked');

        return $this->redirectToRoute('core_account', status: Response::HTTP_SEE_OTHER);
    }

    /**
     * Logs me out of my other sessions: they hold the previous stamp, this one the new.
     */
    #[Route('/sessions/close-others', name: '_sessions_close', methods: ['POST'])]
    public function closeOtherSessions(Request $request): RedirectResponse
    {
        $user = $this->currentUser();
        if (!$this->isCsrfTokenValid('core-sessions-close', $request->getPayload()->getString('_token'))) {
            throw $this->createAccessDeniedException('Invalid CSRF token.');
        }

        $user->renewSessionStamp();
        $this->entityManager->flush();
        $this->tokens->revokeLogins($user);
        $this->addFlash('success', 'core.account.sessions_closed');

        return $this->redirectToRoute('core_account', status: Response::HTTP_SEE_OTHER);
    }

    private function currentUser(): AbstractUser
    {
        $user = $this->getUser();

        return $user instanceof AbstractUser ? $user : throw $this->createAccessDeniedException();
    }
}

<?php

declare(strict_types=1);

namespace CrudKit\Bundle\Controller\Access;

use CrudKit\Bundle\Entity\User\AbstractUser;
use CrudKit\Bundle\User\ImpersonationManager;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;
use Symfony\Component\Security\Core\Authentication\Token\AbstractToken;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;
use Symfony\Component\Security\Core\Authentication\Token\SwitchUserToken;

/**
 * Uses the account of someone else from the back-office, then comes back. POST with a CSRF token,
 * unlike the switch_user of the firewall, which any link can trigger.
 */
#[Route('/impersonation', name: 'core_impersonation_')]
final class ImpersonationController extends AbstractController
{
    /**
     * @param class-string<AbstractUser> $userClass
     */
    public function __construct(
        private readonly ImpersonationManager $manager,
        private readonly TokenStorageInterface $tokenStorage,
        private readonly EntityManagerInterface $entityManager,
        #[Autowire(param: 'crud_kit.user_class')]
        private readonly string $userClass,
        #[Autowire(param: 'crud_kit.impersonation.redirect_path')]
        private readonly ?string $redirectPath,
    ) {
    }

    #[Route('/{id}', name: 'start', requirements: ['id' => Requirement::UUID], methods: ['POST'])]
    public function start(Request $request, string $id): RedirectResponse
    {
        $this->denyAccessUnlessGranted(ImpersonationManager::PERMISSION);
        $this->checkCsrfToken($request, 'core-impersonate-' . $id);
        $target = $this->entityManager->find($this->userClass, $id) ?? throw $this->createNotFoundException();
        $token = $this->tokenStorage->getToken();
        $actor = $token?->getUser();
        if (!$token instanceof AbstractToken || !$actor instanceof AbstractUser || !$this->manager->isAllowed($token, $target)) {
            throw $this->createAccessDeniedException();
        }

        if (!$this->manager->start($actor, $target, $request->getPayload()->getString('code'))) {
            $this->addFlash('error', 'core.impersonation.refused');

            return $this->redirectToRoute('core_security_user_edit', ['id' => $id], Response::HTTP_SEE_OTHER);
        }

        $firewall = method_exists($token, 'getFirewallName') ? $token->getFirewallName() : null;
        $this->tokenStorage->setToken(new SwitchUserToken($target, \is_string($firewall) ? $firewall : 'main', $target->getRoles(), $token));
        // Another account, another session identifier: as after a login
        $request->getSession()->migrate(true);

        return null !== $this->redirectPath
            ? new RedirectResponse($request->getBaseUrl() . $this->redirectPath, Response::HTTP_SEE_OTHER)
            : $this->redirectToRoute('core_home', status: Response::HTTP_SEE_OTHER);
    }

    #[Route('/exit', name: 'exit', methods: ['POST'])]
    public function exit(Request $request): RedirectResponse
    {
        $this->checkCsrfToken($request, 'core-impersonate-exit');
        $token = $this->tokenStorage->getToken();
        if (!$token instanceof SwitchUserToken) {
            throw $this->createAccessDeniedException();
        }

        $this->manager->stop($token);
        $this->tokenStorage->setToken($token->getOriginalToken());
        $request->getSession()->migrate(true);

        return $this->redirectToRoute('core_home', status: Response::HTTP_SEE_OTHER);
    }

    private function checkCsrfToken(Request $request, string $id): void
    {
        if (!$this->isCsrfTokenValid($id, $request->getPayload()->getString('_token'))) {
            throw $this->createAccessDeniedException('Invalid CSRF token.');
        }
    }
}

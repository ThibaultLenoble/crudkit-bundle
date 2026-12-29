<?php

declare(strict_types=1);

namespace CrudKit\Bundle\Controller\Api;

use CrudKit\Bundle\Api\ApiTokenManager;
use CrudKit\Bundle\Entity\User\AbstractUser;
use CrudKit\Bundle\User\ImpersonationManager;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Http\AccessToken\HeaderAccessTokenExtractor;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Uses the account of someone else through the API: a second, short token. The token of the
 * person stays valid; POST /account/logout with the second one ends the impersonation.
 */
#[Route('/impersonation', name: 'core_api_impersonation_', defaults: ['_core_api' => '', '_format' => 'json'])]
final class ApiImpersonationController extends AbstractApiController
{
    /**
     * @param class-string<AbstractUser> $userClass
     */
    public function __construct(
        private readonly ImpersonationManager $manager,
        private readonly ApiTokenManager $tokens,
        private readonly TokenStorageInterface $tokenStorage,
        private readonly EntityManagerInterface $entityManager,
        private readonly TranslatorInterface $translator,
        #[Autowire(param: 'crud_kit.user_class')]
        private readonly string $userClass,
    ) {
    }

    /**
     * {code?}: the code, when the policy of the application asks for one.
     */
    #[Route('/{id}', name: 'start', requirements: ['id' => Requirement::UUID], methods: ['POST'])]
    public function start(Request $request, string $id): JsonResponse
    {
        $this->throttle();
        $this->denyAccessUnlessGranted(ImpersonationManager::PERMISSION);
        // Not from a personal token, often left on a server
        $plain = new HeaderAccessTokenExtractor()->extractAccessToken($request);
        if (null === $plain || true !== $this->tokens->find($plain)?->isLogin()) {
            throw $this->createAccessDeniedException('Needs the token of a login.');
        }
        $target = $this->entityManager->find($this->userClass, $id) ?? throw $this->createNotFoundException();
        $token = $this->tokenStorage->getToken();
        $actor = $token?->getUser();
        if (!$token instanceof TokenInterface || !$actor instanceof AbstractUser || !$this->manager->isAllowed($token, $target)) {
            throw $this->createAccessDeniedException();
        }

        if (!$this->manager->start($actor, $target, self::text(self::payload($request), 'code'))) {
            return self::violation('code', $this->translator->trans('core.impersonation.refused', [], 'CrudKit'));
        }
        [$stored, $value] = $this->tokens->createImpersonation($target, $actor);

        return $this->json(['token' => $value, 'expires_at' => $stored->getExpiresAt()?->format(\DATE_ATOM)], Response::HTTP_CREATED);
    }
}

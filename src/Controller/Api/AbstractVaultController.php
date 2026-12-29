<?php

declare(strict_types=1);

namespace CrudKit\Bundle\Controller\Api;

use CrudKit\Bundle\Entity\User\AbstractUser;
use CrudKit\Bundle\Vault\VaultException;
use CrudKit\Bundle\Vault\VaultManager;
use CrudKit\Bundle\Vault\VaultRenewal;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Calls of the browser on the vault of the current user, the same for the pages of the
 * back-office (session) and for the API (token of a login). The bodies are made by crypto.js.
 */
abstract class AbstractVaultController extends AbstractApiController
{
    /**
     * @param class-string<AbstractUser> $userClass
     */
    public function __construct(
        private readonly VaultManager $vaults,
        private readonly VaultRenewal $renewal,
        private readonly EntityManagerInterface $entityManager,
        private readonly TranslatorInterface $translator,
        #[Autowire(param: 'crud_kit.user_class')]
        private readonly string $userClass,
    ) {
    }

    /**
     * The person behind the request, once it proved to come from them.
     */
    abstract protected function authorize(Request $request): AbstractUser;

    #[Route('/state', name: 'state', methods: ['GET'])]
    public function state(Request $request): JsonResponse
    {
        $this->throttle();

        return $this->json($this->vaults->state($this->authorize($request)));
    }

    #[Route('/create', name: 'create', methods: ['POST'])]
    public function create(Request $request): Response
    {
        return $this->change($request, $this->vaults->create(...), 'public_key', 'private_key', 'recovery_key', 'key');
    }

    #[Route('/passphrase', name: 'passphrase', methods: ['POST'])]
    public function passphrase(Request $request): Response
    {
        return $this->change($request, $this->vaults->changePassphrase(...), 'private_key', 'recovery_key');
    }

    /**
     * Everything new: the pair, the keys, the passphrase and the recovery code. Every access ends.
     */
    #[Route('/renew', name: 'renew', methods: ['POST'])]
    public function renew(Request $request): Response
    {
        return $this->change($request, $this->renewal->renew(...), 'public_key', 'private_key', 'recovery_key', 'key', 'keys');
    }

    /**
     * {values: [{id, from, to}], after}: saves what the browser sealed again, and answers with
     * the next values to seal again. Until there is none.
     */
    #[Route('/reseal', name: 'reseal', methods: ['POST'])]
    public function reseal(Request $request): JsonResponse
    {
        $this->throttle();
        $user = $this->authorize($request);
        $data = self::payload($request);
        if (($unexpected = self::unexpected($data, 'values', 'after')) instanceof JsonResponse) {
            return $unexpected;
        }

        try {
            return $this->json($this->renewal->reseal($user, $data['values'] ?? [], $data['after'] ?? null));
        } catch (VaultException $exception) {
            return $this->refuse($exception);
        }
    }

    /**
     * {code}: the public key of the person who gave it.
     */
    #[Route('/readers/look-up', name: 'look_up', methods: ['POST'])]
    public function lookUp(Request $request): JsonResponse
    {
        $this->throttle();
        $user = $this->authorize($request);

        try {
            return $this->json($this->vaults->lookUp($user, self::text(self::payload($request), 'code')));
        } catch (VaultException $exception) {
            return $this->refuse($exception);
        }
    }

    #[Route('/readers', name: 'allow', methods: ['POST'])]
    public function allow(Request $request): Response
    {
        return $this->change($request, $this->vaults->allow(...), 'code', 'keys', 'proof', 'until');
    }

    #[Route('/readers/{id}/remove', name: 'remove', requirements: ['id' => Requirement::UUID], methods: ['POST'])]
    public function remove(Request $request, string $id): Response
    {
        return $this->change($request, fn (AbstractUser $user, array $data) => $this->vaults->remove($user, $id, $data), 'key', 'readers');
    }

    /**
     * Keys of someone who lets me read.
     */
    #[Route('/keys/{id}', name: 'keys', requirements: ['id' => Requirement::UUID], methods: ['GET'])]
    public function keys(Request $request, string $id): JsonResponse
    {
        $this->throttle();
        $user = $this->authorize($request);
        $owner = $this->entityManager->find($this->userClass, $id);
        $keys = null === $owner ? [] : $this->vaults->keys($owner, $user);

        // The same answer for an unknown user and for one who did not allow it
        return [] !== $keys ? $this->json(['keys' => $keys]) : throw $this->createNotFoundException();
    }

    /**
     * {confirm: true}: what was sealed can never be read again.
     */
    #[Route('/reset', name: 'reset', methods: ['POST'])]
    public function reset(Request $request): Response
    {
        return $this->change($request, function (AbstractUser $user, array $data): void {
            if (true !== ($data['confirm'] ?? null)) {
                throw new VaultException('confirm', 'core.vault.confirm');
            }
            $this->vaults->reset($user);
        }, 'confirm');
    }

    /**
     * @param \Closure(AbstractUser, array<mixed>): void $change
     */
    private function change(Request $request, \Closure $change, string ...$fields): Response
    {
        $this->throttle();
        $user = $this->authorize($request);
        $data = self::payload($request);
        if (($unexpected = self::unexpected($data, ...$fields)) instanceof JsonResponse) {
            return $unexpected;
        }

        try {
            $change($user, $data);
        } catch (VaultException $exception) {
            return $this->refuse($exception);
        }

        return new Response(status: Response::HTTP_NO_CONTENT);
    }

    private function refuse(VaultException $exception): JsonResponse
    {
        return self::violation($exception->field, $this->translator->trans($exception->getMessage(), [], 'CrudKit'));
    }
}

<?php

declare(strict_types=1);

namespace Tlenoble\CoreBundle\Controller\User;

use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Form\FormFactoryInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Tlenoble\CoreBundle\Entity\User\AbstractUser;
use Tlenoble\CoreBundle\EventListener\User\UserLocaleSubscriber;
use Tlenoble\CoreBundle\Form\User\AccountPreferencesType;
use Tlenoble\CoreBundle\Form\User\ChangePasswordType;
use Tlenoble\CoreBundle\User\UserManager;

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
        private readonly FormFactoryInterface $formFactory,
        #[Autowire(param: 'kernel.enabled_locales')]
        private readonly array $enabledLocales,
        #[Autowire(param: 'tlenoble_core.two_factor.enabled')]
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
        if ($password->isSubmitted() && $password->isValid()) {
            $plain = $password->get('password')->getData();
            if (\is_string($plain)) {
                $this->userManager->changePassword($user, $plain);
                $this->addFlash('success', 'core.account.password_changed');

                return $this->redirectToRoute('core_account', status: Response::HTTP_SEE_OTHER);
            }
        }

        $invalid = ($preferences->isSubmitted() && !$preferences->isValid()) || ($password->isSubmitted() && !$password->isValid());
        $response = $this->render('@TlenobleCore/account/index.html.twig', [
            'preferences' => $preferences->createView(),
            'password' => $password->createView(),
            'two_factor' => $this->twoFactor,
        ], new Response(status: $invalid ? Response::HTTP_UNPROCESSABLE_ENTITY : Response::HTTP_OK));
        $response->setPrivate();
        $response->headers->addCacheControlDirective('no-store');

        return $response;
    }
}

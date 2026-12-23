<?php

declare(strict_types=1);

namespace Tlenoble\CoreBundle\Controller\Ui;

use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Cookie;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Display preferences kept in cookies, set by plain forms (no script needed): light, dark or
 * system theme, and the menu folded to its icons or not.
 */
final class ThemeController extends AbstractController
{
    public const string COOKIE = 'core_theme';
    public const array THEMES = ['light', 'dark'];
    public const string MENU_COOKIE = 'core_menu';

    #[Route('/theme', name: 'core_theme', methods: ['POST'])]
    public function __invoke(Request $request): Response
    {
        $response = $this->back($request);
        $theme = $request->getPayload()->getString('theme');
        $response->headers->setCookie(self::cookie(self::COOKIE, \in_array($theme, self::THEMES, true) ? $theme : null));

        return $response;
    }

    #[Route('/menu', name: 'core_menu_fold', methods: ['POST'])]
    public function menu(Request $request): Response
    {
        $response = $this->back($request);
        $response->headers->setCookie(self::cookie(self::MENU_COOKIE, 'folded' === $request->getPayload()->getString('menu') ? 'folded' : null));

        return $response;
    }

    /**
     * Back to the page the form was on, and only to a page of this site. The script that sends
     * the form in the background (display.js) gets an empty answer: the page is already updated.
     */
    private function back(Request $request): Response
    {
        if (!$this->isCsrfTokenValid('core-display', $request->getPayload()->getString('_display_token'))) {
            throw $this->createAccessDeniedException('Invalid CSRF token.');
        }
        if ($request->isXmlHttpRequest()) {
            return new Response(status: Response::HTTP_NO_CONTENT);
        }

        $target = $request->getPayload()->getString('target');
        $target = 1 === preg_match('#^/(?![/\\\\])[^\s]*$#', $target) ? $target : $this->generateUrl('core_home');

        return new RedirectResponse($target, Response::HTTP_SEE_OTHER);
    }

    /**
     * A value for a year, or the cookie removed when null.
     */
    private static function cookie(string $name, ?string $value): Cookie
    {
        return null === $value
            ? Cookie::create($name, null, 1)
            : Cookie::create($name, $value, new \DateTimeImmutable('+1 year'), '/', null, null, true, false, Cookie::SAMESITE_LAX);
    }
}

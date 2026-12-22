<?php

declare(strict_types=1);

namespace Tlenoble\CoreBundle\Controller;

use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Cookie;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Light, dark or system theme, kept in a cookie: a plain form, no script needed.
 */
final class ThemeController extends AbstractController
{
    public const string COOKIE = 'core_theme';
    public const array THEMES = ['light', 'dark'];

    #[Route('/theme', name: 'core_theme', methods: ['POST'])]
    public function __invoke(Request $request): RedirectResponse
    {
        if (!$this->isCsrfTokenValid('core-theme', $request->getPayload()->getString('_theme_token'))) {
            throw $this->createAccessDeniedException('Invalid CSRF token.');
        }

        $theme = $request->getPayload()->getString('theme');
        // Back to the page the form was on, and only to a page of this site
        $target = $request->getPayload()->getString('target');
        $target = 1 === preg_match('#^/(?![/\\\\])[^\s]*$#', $target) ? $target : $this->generateUrl('core_home');

        $response = new RedirectResponse($target, Response::HTTP_SEE_OTHER);
        $response->headers->setCookie(\in_array($theme, self::THEMES, true)
            ? Cookie::create(self::COOKIE, $theme, new \DateTimeImmutable('+1 year'), '/', null, null, true, false, Cookie::SAMESITE_LAX)
            : Cookie::create(self::COOKIE, null, 1));

        return $response;
    }
}

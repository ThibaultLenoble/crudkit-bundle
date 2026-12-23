<?php

declare(strict_types=1);

namespace Tlenoble\CoreBundle\Controller\User;

use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;
use Doctrine\ORM\EntityManagerInterface;
use OTPHP\TOTP;
use Psr\Clock\ClockInterface;
use Scheb\TwoFactorBundle\Model\Totp\TotpConfigurationInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Tlenoble\CoreBundle\Entity\User\AbstractUser;

/**
 * Enrolment and removal of two-factor authentication (TOTP app + 10 backup codes) by the user.
 * The secret is only saved once the user proved their app produces valid codes.
 */
final class TwoFactorController extends AbstractController
{
    private const string SESSION_SECRET = '_tlenoble_core_pending_totp';
    private const int BACKUP_CODES = 10;

    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        #[Autowire(param: 'tlenoble_core.two_factor.enabled')]
        private readonly bool $enabled,
        #[Autowire(param: 'tlenoble_core.two_factor.issuer')]
        private readonly string $issuer,
        private readonly ClockInterface $clock,
    ) {
    }

    public function manage(Request $request): Response
    {
        $user = $this->user();
        $session = $request->getSession();

        if ($user->isTotpAuthenticationEnabled()) {
            return $this->noStore($this->render('@TlenobleCore/account/two_factor.html.twig', [
                'enabled' => true,
                'backup_codes_left' => $user->countBackupCodes(),
            ]));
        }

        $secret = $session->get(self::SESSION_SECRET);
        if (!\is_string($secret)) {
            // 160 bits, the size RFC 4226 recommends and every app supports
            $secret = TOTP::generate($this->clock, 20)->getSecret();
            $session->set(self::SESSION_SECRET, $secret);
        }
        $totp = $this->totp($secret, $user);

        $error = false;
        if ($request->isMethod('POST')) {
            if (!$this->isCsrfTokenValid('core-2fa-enable', $request->getPayload()->getString('_token'))) {
                throw $this->createAccessDeniedException('Invalid CSRF token.');
            }

            if (self::verify($totp, $request)) {
                $codes = self::backupCodes();
                $user->enableTotp($secret, $codes);
                $this->entityManager->flush();
                $session->remove(self::SESSION_SECRET);

                // Shown once; the session ends with the next request (security setting changed)
                return $this->noStore($this->render('@TlenobleCore/account/two_factor_codes.html.twig', ['codes' => $codes]));
            }
            $error = true;
        }

        return $this->noStore($this->render('@TlenobleCore/account/two_factor.html.twig', [
            'enabled' => false,
            'secret' => $secret,
            'provisioning_uri' => $totp->getProvisioningUri(),
            'qr_code' => self::qrCode($totp->getProvisioningUri()),
            'error' => $error,
        ], $error ? new Response(status: Response::HTTP_UNPROCESSABLE_ENTITY) : null));
    }

    public function disable(Request $request): RedirectResponse
    {
        $user = $this->user();
        if (!$this->isCsrfTokenValid('core-2fa-disable', $request->getPayload()->getString('_token'))) {
            throw $this->createAccessDeniedException('Invalid CSRF token.');
        }

        $configuration = $user->getTotpAuthenticationConfiguration();
        if (!$configuration instanceof TotpConfigurationInterface || !self::verify($this->totp($configuration->getSecret(), $user), $request)) {
            $this->addFlash('error', 'core.two_factor.invalid_code');

            return $this->redirectToRoute('core_account_two_factor', status: Response::HTTP_SEE_OTHER);
        }

        $user->disableTotp();
        $this->entityManager->flush();
        $this->addFlash('success', 'core.two_factor.disabled');

        return $this->redirectToRoute('core_login', status: Response::HTTP_SEE_OTHER);
    }

    private function user(): AbstractUser
    {
        if (!$this->enabled) {
            throw $this->createNotFoundException('Two-factor authentication is disabled.');
        }

        $user = $this->getUser();
        if (!$user instanceof AbstractUser) {
            throw $this->createAccessDeniedException();
        }

        return $user;
    }

    private function totp(string $secret, AbstractUser $user): TOTP
    {
        $label = $user->getEmail();
        if ('' === $secret || '' === $label || '' === $this->issuer) {
            throw new \LogicException('A TOTP needs a secret, a label and an issuer.');
        }

        $totp = TOTP::createFromSecret($secret, $this->clock);
        $totp->setLabel($label);
        $totp->setIssuer($this->issuer);

        return $totp;
    }

    /**
     * QR code of the provisioning URI as an SVG data URI, drawn here: the secret never reaches a
     * third-party service, and an <img> keeps the page free of inline markup (strict CSP).
     */
    private static function qrCode(string $uri): string
    {
        $writer = new Writer(new ImageRenderer(new RendererStyle(240, 2), new SvgImageBackEnd()));

        return 'data:image/svg+xml;base64,' . base64_encode($writer->writeString($uri));
    }

    /**
     * Accepts the code of the previous or next 30-second window too (clock drift), never more.
     */
    private static function verify(TOTP $totp, Request $request): bool
    {
        $code = substr(preg_replace('/\D/', '', $request->getPayload()->getString('code')) ?? '', 0, 6);

        return 6 === \strlen($code) && $totp->verify($code, null, 10);
    }

    /**
     * @return list<string> 10 codes of 10 characters from an alphabet without look-alikes (~50 bits each)
     */
    private static function backupCodes(): array
    {
        $alphabet = 'abcdefghjkmnpqrstuvwxyz23456789';
        $codes = [];
        for ($i = 0; $i < self::BACKUP_CODES; ++$i) {
            $code = '';
            for ($j = 0; $j < 10; ++$j) {
                $code .= $alphabet[random_int(0, \strlen($alphabet) - 1)];
            }
            $codes[] = $code;
        }

        return $codes;
    }

    private function noStore(Response $response): Response
    {
        $response->setPrivate();
        $response->headers->addCacheControlDirective('no-store');

        return $response;
    }
}

<?php

declare(strict_types=1);

namespace CrudKit\Bundle\User;

use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;
use CrudKit\Bundle\Entity\User\AbstractUser;
use Doctrine\ORM\EntityManagerInterface;
use OTPHP\TOTP;
use Psr\Clock\ClockInterface;
use Scheb\TwoFactorBundle\Model\Totp\TotpConfigurationInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\DependencyInjection\Attribute\Target;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;

/**
 * Two-factor authentication of the accounts (authentication app and backup codes), shared by the
 * back-office and the API.
 */
final class TwoFactorManager
{
    private const int BACKUP_CODES = 10;

    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly ClockInterface $clock,
        #[Target('crud_kit_two_factor.limiter')]
        private readonly RateLimiterFactoryInterface $secondStepLimiter,
        #[Target('crud_kit_code_login.limiter')]
        private readonly RateLimiterFactoryInterface $codeLimiter,
        #[Target('crud_kit_code_login_day.limiter')]
        private readonly RateLimiterFactoryInterface $dailyCodeLimiter,
        #[Target('crud_kit_code_reuse.limiter')]
        private readonly RateLimiterFactoryInterface $reuseLimiter,
        #[Autowire(param: 'crud_kit.two_factor.enabled')]
        private readonly bool $enabled,
        #[Autowire(param: 'crud_kit.two_factor.require_password')]
        private readonly bool $requirePassword,
        #[Autowire(param: 'crud_kit.two_factor.issuer')]
        private readonly string $issuer,
    ) {
    }

    public function isEnabled(): bool
    {
        return $this->enabled;
    }

    /**
     * Whether a code may replace the password (crud_kit.two_factor.require_password).
     */
    public function acceptsCodeAlone(): bool
    {
        return $this->enabled && !$this->requirePassword;
    }

    public function generateSecret(): string
    {
        // 160 bits, the size RFC 4226 recommends and every app supports
        return TOTP::generate($this->clock, 20)->getSecret();
    }

    public function provisioningUri(AbstractUser $user, #[\SensitiveParameter] string $secret): string
    {
        return $this->totp($secret, $user)->getProvisioningUri();
    }

    /**
     * Turns two-factor authentication on, once the user proved the app produces valid codes.
     *
     * @return list<string>|null the backup codes, to show once; null for a wrong code
     */
    public function enable(AbstractUser $user, #[\SensitiveParameter] string $secret, #[\SensitiveParameter] string $code): ?array
    {
        if (!self::matches($this->totp($secret, $user), $code)) {
            return null;
        }

        $codes = self::backupCodes();
        $user->enableTotp($secret, $codes);
        $this->entityManager->flush();

        return $codes;
    }

    /**
     * Turns it off with a valid code of the app.
     */
    public function disable(AbstractUser $user, #[\SensitiveParameter] string $code): bool
    {
        $totp = $this->userTotp($user);
        if (!$totp instanceof TOTP || !self::matches($totp, $code)) {
            return false;
        }

        $user->disableTotp();
        $this->entityManager->flush();

        return true;
    }

    /**
     * Code given after the right password: null once there were too many attempts.
     */
    public function verifySecondStep(AbstractUser $user, #[\SensitiveParameter] string $code): ?bool
    {
        $limiter = $this->secondStepLimiter->create($user->getUserIdentifier());
        if (!$limiter->consume()->isAccepted()) {
            return null;
        }
        if (!$this->consumeCode($user, $code)) {
            return false;
        }
        $limiter->reset();

        return true;
    }

    /**
     * Code given instead of the password. Too many attempts read as a wrong code: an answer of
     * its own would tell which accounts have two-factor authentication. The password followed by
     * the code still works then, so nobody can lock someone else out.
     */
    public function verifyAlone(AbstractUser $user, #[\SensitiveParameter] string $code): bool
    {
        if (!$this->acceptsCodeAlone() || !$user->isTotpAuthenticationEnabled() || !self::looksLikeACode($code)) {
            return false;
        }

        $limiter = $this->codeLimiter->create($user->getUserIdentifier());
        $daily = $this->dailyCodeLimiter->create($user->getUserIdentifier());
        if (!$limiter->consume()->isAccepted() || !$daily->consume()->isAccepted() || !$this->consumeCode($user, $code)) {
            return false;
        }
        // Not the daily one: each login of the user would give new attempts to someone guessing
        $limiter->reset();

        return true;
    }

    /**
     * QR code of the provisioning URI as an SVG data URI, drawn here: the secret never reaches a
     * third-party service, and an <img> keeps the page free of inline markup (strict CSP).
     */
    public static function qrCode(#[\SensitiveParameter] string $uri): string
    {
        $writer = new Writer(new ImageRenderer(new RendererStyle(240, 2), new SvgImageBackEnd()));

        return 'data:image/svg+xml;base64,' . base64_encode($writer->writeString($uri));
    }

    /**
     * A code of the app or a backup code, each accepted once.
     */
    private function consumeCode(AbstractUser $user, #[\SensitiveParameter] string $code): bool
    {
        $totp = $this->userTotp($user);
        if (!$totp instanceof TOTP) {
            return false;
        }
        if (self::matches($totp, $code)) {
            return $this->reuseLimiter->create($user->getId()->toRfc4122() . '-' . self::digits($code))->consume()->isAccepted();
        }
        if (!$user->isBackupCode($code)) {
            return false;
        }
        $user->invalidateBackupCode($code);
        $this->entityManager->flush();

        return true;
    }

    private function userTotp(AbstractUser $user): ?TOTP
    {
        $configuration = $user->getTotpAuthenticationConfiguration();

        return $configuration instanceof TotpConfigurationInterface ? $this->totp($configuration->getSecret(), $user) : null;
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
     * 6 digits, or a backup code (of 10 characters before 2.0): anything else is a password, and costs no attempt.
     */
    private static function looksLikeACode(#[\SensitiveParameter] string $code): bool
    {
        return 1 === preg_match('/^(?:\d{3}\s?\d{3}|[a-z0-9]{10}(?:[a-z0-9]{6})?)$/', trim($code));
    }

    /**
     * Accepts the code of the previous or next 30-second window too (clock drift), never more.
     */
    private static function matches(TOTP $totp, #[\SensitiveParameter] string $code): bool
    {
        $digits = self::digits($code);

        return 6 === \strlen($digits) && $totp->verify($digits, null, 10);
    }

    private static function digits(#[\SensitiveParameter] string $code): string
    {
        // Typed as "123 456" by some; a backup code holds letters and is not one of the app
        $code = preg_replace('/\s/', '', $code) ?? '';

        return ctype_digit($code) ? $code : '';
    }

    /**
     * @return list<string> 10 codes of 16 characters from an alphabet without look-alikes (79 bits each: their hashes, if leaked, cannot be searched)
     */
    private static function backupCodes(): array
    {
        $alphabet = 'abcdefghjkmnpqrstuvwxyz23456789';
        $codes = [];
        for ($i = 0; $i < self::BACKUP_CODES; ++$i) {
            $code = '';
            for ($j = 0; $j < 16; ++$j) {
                $code .= $alphabet[random_int(0, \strlen($alphabet) - 1)];
            }
            $codes[] = $code;
        }

        return $codes;
    }
}

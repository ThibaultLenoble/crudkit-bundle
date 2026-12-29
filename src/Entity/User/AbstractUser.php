<?php

declare(strict_types=1);

namespace CrudKit\Bundle\Entity\User;

use CrudKit\Bundle\Audit\Attribute\Sensitive;
use CrudKit\Bundle\Validator\User\UniqueEmail;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Scheb\TwoFactorBundle\Model\BackupCodeInterface;
use Scheb\TwoFactorBundle\Model\Totp\TotpConfiguration;
use Scheb\TwoFactorBundle\Model\Totp\TotpConfigurationInterface;
use Scheb\TwoFactorBundle\Model\Totp\TwoFactorInterface as TotpTwoFactorInterface;
use Symfony\Bridge\Doctrine\Types\UuidType;
use Symfony\Component\Security\Core\User\EquatableInterface;
use Symfony\Component\Security\Core\User\PasswordAuthenticatedUserInterface;
use Symfony\Component\Security\Core\User\UserInterface;
use Symfony\Component\Uid\Uuid;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Base of the application's user entity: `class User extends AbstractUser` with `#[ORM\Entity]`,
 * then `crud_kit.user_class: App\Entity\User`. Add fields there, not here.
 *
 * Identifiers are UUID v7: not guessable from one another (no enumeration through URLs) and
 * still ordered in time, so the primary key index stays compact.
 */
#[ORM\MappedSuperclass]
#[UniqueEmail]
abstract class AbstractUser implements UserInterface, PasswordAuthenticatedUserInterface, EquatableInterface, TotpTwoFactorInterface, BackupCodeInterface
{
    public const string ROLE_PATTERN = '/^ROLE_[A-Z0-9_]+$/';

    #[ORM\Id]
    #[ORM\Column(type: UuidType::NAME, unique: true)]
    private Uuid $id;

    #[ORM\Column(length: 180, unique: true)]
    #[Assert\NotBlank]
    #[Assert\Email(mode: Assert\Email::VALIDATION_MODE_STRICT)]
    #[Assert\Length(max: 180)]
    private string $email = '';

    /**
     * Keyed hash of the address, a column only when addresses are encrypted (EncryptedUserListener).
     */
    #[Sensitive]
    private ?string $emailIndex = null;

    /**
     * @var list<string>
     */
    #[ORM\Column(type: Types::JSON)]
    #[Assert\All([new Assert\Regex(self::ROLE_PATTERN)])]
    private array $roles = [];

    #[Sensitive]
    #[ORM\Column]
    private string $password = '';

    #[ORM\Column(options: ['default' => true])]
    private bool $enabled = true;

    /**
     * Interface language; null follows the application default.
     */
    #[ORM\Column(length: 12, nullable: true)]
    #[Assert\Locale]
    private ?string $locale = null;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE)]
    private \DateTimeImmutable $createdAt;

    /**
     * SHA-256 of the pending password reset token: the token itself is only in the e-mail.
     */
    #[Sensitive]
    #[ORM\Column(length: 64, unique: true, nullable: true)]
    private ?string $passwordResetHash = null;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $passwordResetExpiresAt = null;

    /**
     * TOTP secret (base32) once two-factor authentication is enabled.
     */
    #[Sensitive]
    #[ORM\Column(length: 128, nullable: true)]
    private ?string $totpSecret = null;

    /**
     * SHA-256 of the unused backup codes: each code works once.
     *
     * @var list<string>
     */
    #[Sensitive]
    #[ORM\Column(type: Types::JSON, options: ['default' => '[]'])]
    private array $backupCodeHashes = [];

    /**
     * Changed to log the user out of every other session (compared by isEqualTo()).
     */
    #[Sensitive]
    #[ORM\Column(length: 32, options: ['default' => ''])]
    private string $sessionStamp = '';

    public function __construct()
    {
        $this->id = Uuid::v7();
        $this->createdAt = new \DateTimeImmutable();
    }

    public function getId(): Uuid
    {
        return $this->id;
    }

    public function getEmail(): string
    {
        return $this->email;
    }

    /**
     * Stored trimmed and lowercased: one account per address, whatever the case typed at login.
     */
    public function setEmail(string $email): static
    {
        $email = mb_strtolower(trim($email));
        if ('' !== $this->email && $email !== $this->email) {
            // The sessions do not hold the address: the stamp ends them (isEqualTo())
            $this->renewSessionStamp();
        }
        $this->email = $email;

        return $this;
    }

    /**
     * @internal called by EncryptedUserListener
     *
     * @return bool whether it changed
     */
    public function indexEmail(string $index): bool
    {
        $changed = $index !== $this->emailIndex;
        $this->emailIndex = $index;

        return $changed;
    }

    /**
     * The id, not the address: Symfony writes it in its logs, the sessions and the caches.
     */
    public function getUserIdentifier(): string
    {
        return $this->id->toRfc4122();
    }

    /**
     * @return list<string> the stored roles plus ROLE_USER, which every user has
     */
    public function getRoles(): array
    {
        return array_values(array_unique([...$this->roles, 'ROLE_USER']));
    }

    /**
     * @param list<string> $roles
     */
    public function setRoles(array $roles): static
    {
        $this->roles = array_values(array_unique(array_diff($roles, ['ROLE_USER'])));

        return $this;
    }

    public function getPassword(): string
    {
        return $this->password;
    }

    /**
     * Takes the hash, never the plain password: see UserManager.
     */
    public function setPassword(string $hashedPassword): static
    {
        $this->password = $hashedPassword;

        return $this;
    }

    public function isEnabled(): bool
    {
        return $this->enabled;
    }

    public function setEnabled(bool $enabled): static
    {
        $this->enabled = $enabled;

        return $this;
    }

    public function getLocale(): ?string
    {
        return $this->locale;
    }

    public function setLocale(?string $locale): static
    {
        $this->locale = null === $locale || '' === $locale ? null : $locale;

        return $this;
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }

    /**
     * A new request replaces the previous token: only the last e-mail works.
     */
    public function startPasswordReset(string $tokenHash, \DateTimeImmutable $expiresAt): void
    {
        $this->passwordResetHash = $tokenHash;
        $this->passwordResetExpiresAt = $expiresAt;
    }

    public function clearPasswordReset(): void
    {
        $this->passwordResetHash = null;
        $this->passwordResetExpiresAt = null;
    }

    public function isPasswordResetPending(\DateTimeImmutable $now): bool
    {
        return null !== $this->passwordResetHash && $this->passwordResetExpiresAt instanceof \DateTimeImmutable && $now < $this->passwordResetExpiresAt;
    }

    public function isTotpAuthenticationEnabled(): bool
    {
        return null !== $this->totpSecret;
    }

    public function getTotpAuthenticationUsername(): string
    {
        return $this->email;
    }

    public function getTotpAuthenticationConfiguration(): ?TotpConfigurationInterface
    {
        return null === $this->totpSecret ? null : new TotpConfiguration($this->totpSecret, TotpConfiguration::ALGORITHM_SHA1, 30, 6);
    }

    /**
     * @param list<string> $backupCodes plain codes, shown once to the user
     */
    public function enableTotp(#[\SensitiveParameter] string $secret, #[\SensitiveParameter] array $backupCodes): void
    {
        $this->totpSecret = $secret;
        $this->backupCodeHashes = array_map(static fn (string $code): string => hash('sha256', $code), $backupCodes);
    }

    public function disableTotp(): void
    {
        $this->totpSecret = null;
        $this->backupCodeHashes = [];
    }

    public function isBackupCode(#[\SensitiveParameter] string $code): bool
    {
        $hash = hash('sha256', trim($code));

        return array_any($this->backupCodeHashes, static fn (string $stored): bool => hash_equals($stored, $hash));
    }

    public function invalidateBackupCode(#[\SensitiveParameter] string $code): void
    {
        $hash = hash('sha256', trim($code));
        $this->backupCodeHashes = array_values(array_filter($this->backupCodeHashes, static fn (string $stored): bool => !hash_equals($stored, $hash)));
    }

    public function countBackupCodes(): int
    {
        return \count($this->backupCodeHashes);
    }

    /**
     * The session keeps what isEqualTo() compares, and no personal data: neither the address nor
     * the fields of the application, since the user is reloaded on each request. It holds a
     * checksum of the password hash, never the hash itself.
     *
     * @return array<mixed>
     */
    public function __serialize(): array
    {
        $prefix = "\0" . self::class . "\0";
        $data = array_filter((array) $this, static fn (string $property): bool => str_starts_with($property, $prefix), \ARRAY_FILTER_USE_KEY);
        $data[$prefix . 'email'] = '';
        $data[$prefix . 'emailIndex'] = null;
        $data["\0" . self::class . "\0password"] = hash('crc32c', $this->password);
        $data["\0" . self::class . "\0passwordResetHash"] = null;
        // Only whether two-factor authentication is on: the secret and codes stay in the database
        $data["\0" . self::class . "\0totpSecret"] = null === $this->totpSecret ? null : 'enabled';
        $data["\0" . self::class . "\0backupCodeHashes"] = [];

        return $data;
    }

    /**
     * Logs the user out of every session but the current one: the others keep the old stamp,
     * the current one stores the new stamp with the user at the end of the request.
     */
    public function renewSessionStamp(): void
    {
        $this->sessionStamp = bin2hex(random_bytes(16));
    }

    /**
     * Compares the user stored in the session with the one reloaded on each request: any change
     * of password, e-mail, roles, status, two-factor setting or session stamp logs the user out.
     */
    public function isEqualTo(UserInterface $user): bool
    {
        if (!$user instanceof self) {
            return false;
        }

        $roles = $this->getRoles();
        $sessionRoles = $user->getRoles();
        sort($roles);
        sort($sessionRoles);

        return $user->id->equals($this->id)
            && $user->enabled && $this->enabled
            && $sessionRoles === $roles
            && $user->isTotpAuthenticationEnabled() === $this->isTotpAuthenticationEnabled()
            && hash_equals($user->sessionStamp, $this->sessionStamp)
            && hash_equals(self::passwordChecksum($user->password), self::passwordChecksum($this->password));
    }

    /**
     * Either side may be the session copy, which holds the checksum (8 hex characters, never
     * the shape of a hash) instead of the hash.
     */
    private static function passwordChecksum(string $password): string
    {
        return 8 === \strlen($password) && ctype_xdigit($password) ? $password : hash('crc32c', $password);
    }
}

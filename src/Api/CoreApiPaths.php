<?php

declare(strict_types=1);

namespace CrudKit\Bundle\Api;

use CrudKit\Bundle\Access\SecurityModel;
use CrudKit\Bundle\User\ImpersonationManager;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;

/**
 * OpenAPI paths of the core calls that are enabled: login and account (crud_kit.api.auth), roles
 * and users (crud_kit.api.admin) for whoever may manage them.
 */
final class CoreApiPaths
{
    /** Method, path, summary, fields of the body, status, fields of the answer (null: no body) */
    private const array AUTH = [
        ['post', '/login', 'Log in with a password, a two-factor code, or both', ['email', 'password', 'code'], 200, ['token', 'expires_at']],
        ['post', '/password/forgot', 'Send a password reset link', ['email'], 202, null],
        ['post', '/password/reset', 'Choose a password with the token of an e-mail', ['token', 'password'], 204, null],
        ['get', '/account', 'Read my account', [], 200, ['id', 'email', 'locale', 'roles', 'two_factor', 'impersonated', 'backup_codes_left']],
        ['patch', '/account', 'Change my language', ['locale'], 200, ['id', 'email', 'locale', 'roles', 'two_factor', 'impersonated', 'backup_codes_left']],
        ['post', '/account/password', 'Change my password; ends every login', ['current', 'password'], 200, ['token', 'expires_at']],
        ['post', '/account/logout', 'Log out', [], 204, null],
        ['post', '/account/sessions/close-others', 'End my other logins', [], 204, null],
        ['get', '/account/tokens', 'List my tokens', [], 200, ['items']],
        ['delete', '/account/tokens/{id}', 'Revoke one of my tokens', [], 204, null],
    ];

    private const array REGISTRATION = [['post', '/account/register', 'Create an account', ['email', 'locale'], 202, null]];

    private const array TWO_FACTOR = [
        ['post', '/account/two-factor/start', 'Get a secret for an authentication app', ['password'], 200, ['secret', 'provisioning_uri', 'qr_code']],
        ['post', '/account/two-factor/enable', 'Turn two-factor authentication on', ['code'], 200, ['backup_codes']],
        ['post', '/account/two-factor/disable', 'Turn two-factor authentication off', ['code'], 204, null],
    ];

    private const array ADMIN = [
        ['get', '/security/permissions', 'List the permissions and the roles that hold them', [], 200, ['items']],
        ['get', '/security/roles', 'List the roles', [], 200, ['items']],
        ['post', '/security/roles', 'Create a role', ['code', 'label', 'parents', 'permissions'], 201, self::ROLE],
        ['get', '/security/roles/{id}', 'Read a role', [], 200, self::ROLE],
        ['patch', '/security/roles/{id}', 'Update a role (by code for a role of the configuration: permissions only)', ['label', 'parents', 'permissions'], 200, self::ROLE],
        ['delete', '/security/roles/{id}', 'Delete a role', [], 204, null],
        ['get', '/security/users', 'List the users', [], 200, ['items', 'total', 'page', 'perPage', 'pageCount']],
        ['post', '/security/users', 'Invite a user', ['email', 'roles'], 201, self::USER],
        ['get', '/security/users/{id}', 'Read a user', [], 200, self::USER],
        ['patch', '/security/users/{id}', 'Change the roles or the status of a user', ['roles', 'enabled'], 200, self::USER],
    ];

    private const array IMPERSONATION = [
        ['post', '/impersonation/{id}', 'Use the account of a user, with a short token', ['code'], 201, ['token', 'expires_at']],
    ];

    private const array VAULT = [
        ['get', '/account/vault/state', 'Read my wrapped keys and who may read my vault', [], 200, ['user', 'vault', 'readers', 'ended', 'owners']],
        ['post', '/account/vault/create', 'Create my vault', ['public_key', 'private_key', 'recovery_key', 'key'], 204, null],
        ['post', '/account/vault/passphrase', 'Change my passphrase', ['private_key', 'recovery_key'], 204, null],
        ['post', '/account/vault/renew', 'Change every key of my vault; ends every access', ['public_key', 'private_key', 'recovery_key', 'key', 'keys'], 204, null],
        ['post', '/account/vault/reseal', 'Save values sealed again, and get the next ones under a former key', ['values', 'after'], 200, ['values', 'after', 'left']],
        ['post', '/account/vault/readers/look-up', 'Get the public key of the person who gave a code', ['code'], 200, ['id', 'public_key']],
        ['post', '/account/vault/readers', 'Let someone read my vault', ['code', 'keys', 'proof', 'until'], 204, null],
        ['post', '/account/vault/readers/{id}/remove', 'End the access of someone', ['key', 'readers'], 204, null],
        ['get', '/account/vault/keys/{id}', 'Get the wrapped keys of someone who lets me read', [], 200, ['keys']],
        ['post', '/account/vault/reset', 'Start over; what was sealed is lost', ['confirm'], 204, null],
    ];

    private const array ROLE = ['id', 'code', 'label', 'parents', 'permissions'];
    private const array USER = ['id', 'email', 'roles', 'enabled', 'locale', 'two_factor', 'created_at'];

    /** Fields that are not a plain string */
    private const array TYPES = [
        'roles' => ['type' => 'array', 'items' => ['type' => 'string']],
        'parents' => ['type' => ['array', 'null'], 'items' => ['type' => 'string']],
        'permissions' => ['type' => 'array', 'items' => ['type' => 'string']],
        'backup_codes' => ['type' => 'array', 'items' => ['type' => 'string']],
        'items' => ['type' => 'array', 'items' => ['type' => 'object']],
        'vault' => ['type' => ['object', 'null']],
        'private_key' => ['type' => 'object'],
        'recovery_key' => ['type' => 'object'],
        'key' => ['type' => 'object'],
        'keys' => ['type' => 'array', 'items' => ['type' => 'object']],
        'readers' => ['type' => 'array', 'items' => ['type' => 'object']],
        'values' => ['type' => 'array', 'items' => ['type' => 'object']],
        'after' => ['type' => ['string', 'null']],
        'left' => ['type' => 'integer'],
        'ended' => ['type' => 'array', 'items' => ['type' => 'string', 'format' => 'uuid']],
        'owners' => ['type' => 'array', 'items' => ['type' => 'object']],
        'until' => ['type' => ['string', 'null'], 'format' => 'date'],
        'confirm' => ['type' => 'boolean'],
        'enabled' => ['type' => 'boolean'],
        'two_factor' => ['type' => 'boolean'],
        'impersonated' => ['type' => 'boolean'],
        'backup_codes_left' => ['type' => 'integer'],
        'total' => ['type' => 'integer'],
        'page' => ['type' => 'integer'],
        'perPage' => ['type' => 'integer'],
        'pageCount' => ['type' => 'integer'],
        'locale' => ['type' => ['string', 'null']],
        'expires_at' => ['type' => 'string', 'format' => 'date-time'],
        'created_at' => ['type' => 'string', 'format' => 'date-time'],
    ];

    /** Open to anonymous clients */
    private const array ANONYMOUS = ['/login', '/password/forgot', '/password/reset', '/account/register'];

    public function __construct(
        private readonly AuthorizationCheckerInterface $authorizationChecker,
        #[Autowire(param: 'crud_kit.api.prefix')]
        private readonly string $prefix,
        #[Autowire(param: 'crud_kit.api.auth.enabled')]
        private readonly bool $auth,
        #[Autowire(param: 'crud_kit.api.auth.registration')]
        private readonly bool $registration,
        #[Autowire(param: 'crud_kit.two_factor.enabled')]
        private readonly bool $twoFactor,
        #[Autowire(param: 'crud_kit.api.admin')]
        private readonly bool $admin,
        #[Autowire(param: 'crud_kit.impersonation.enabled')]
        private readonly bool $impersonation,
        #[Autowire(param: 'crud_kit.vault.enabled')]
        private readonly bool $vault,
    ) {
    }

    /**
     * @return array<string, array<string, array<string, mixed>>>
     */
    public function create(): array
    {
        $operations = [
            ...$this->auth ? self::AUTH : [],
            ...$this->auth && $this->registration ? self::REGISTRATION : [],
            ...$this->auth && $this->twoFactor ? self::TWO_FACTOR : [],
            ...$this->auth && $this->vault ? self::VAULT : [],
            ...$this->admin && $this->authorizationChecker->isGranted(SecurityModel::MANAGE) ? self::ADMIN : [],
            ...$this->auth && $this->impersonation && $this->authorizationChecker->isGranted(ImpersonationManager::PERMISSION) ? self::IMPERSONATION : [],
        ];

        $paths = [];
        foreach ($operations as [$method, $path, $summary, $body, $status, $answer]) {
            $paths[$this->prefix . $path][$method] = self::operation($path, $summary, $body, $status, $answer);
        }

        return $paths;
    }

    /**
     * @param list<string>      $body
     * @param list<string>|null $answer
     *
     * @return array<string, mixed>
     */
    private static function operation(string $path, string $summary, array $body, int $status, ?array $answer): array
    {
        $problem = ['content' => ['application/problem+json' => ['schema' => ['$ref' => '#/components/schemas/Problem']]]];
        $operation = ['tags' => [str_starts_with($path, '/security') || str_starts_with($path, '/impersonation') ? 'security' : 'account'], 'summary' => $summary];
        if (\in_array($path, self::ANONYMOUS, true)) {
            $operation['security'] = [];
        }
        if (str_contains($path, '{id}')) {
            $operation['parameters'] = [['name' => 'id', 'in' => 'path', 'required' => true, 'schema' => ['type' => 'string']]];
        }
        if ([] !== $body) {
            $operation['requestBody'] = ['required' => true, 'content' => ['application/json' => ['schema' => self::schema($body)]]];
        }
        $operation['responses'] = [
            (string) $status => ['description' => 'Done'] + (null === $answer ? [] : ['content' => ['application/json' => ['schema' => self::schema($answer)]]]),
            '401' => ['description' => 'Missing or invalid credentials'] + $problem,
            '422' => ['description' => 'Invalid'] + $problem,
            '429' => ['description' => 'Too many requests'] + $problem,
        ];

        return $operation;
    }

    /**
     * @param list<string> $fields
     *
     * @return array<string, mixed>
     */
    private static function schema(array $fields): array
    {
        $properties = [];
        foreach ($fields as $field) {
            $properties[$field] = self::TYPES[$field] ?? ['type' => 'string'];
        }

        return ['type' => 'object', 'properties' => $properties];
    }
}

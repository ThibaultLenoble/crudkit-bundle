# Without the back-office

CrudKit works without its pages, in two ways:

- **API only**: a single-page or mobile application talks to the JSON API.
- **A front end of your own**: your controllers and templates use the services of the bundle (`UserManager`, `ResourceLister`, the voters, the activity log), with or without the API.

```yaml
# config/packages/crud_kit.yaml
crud_kit:
    user_class: App\Entity\User
    admin: false                 # none of the back-office routes exist: 404
    api:
        prefix: /api             # /admin/api by default
        role: ROLE_USER          # any account may call the API; the rights of each action still apply
        auth:                    # login and account through the API
            enabled: true
            registration: true   # anyone may sign up, without any role
            token_lifetime: 604800
        admin: true              # roles, permissions, users and activity log through the API
    password_reset:
        from_email: no-reply@example.com
        url: 'https://app.example.com/reset?token={token}'   # required without the back-office
```

The routes are still imported with `config/routes/crud_kit.yaml` (see the README).

## Firewall

The rules on `^/admin` do not cover an API that moved. Protect its new prefix:

```yaml
# config/packages/security.yaml
security:
    providers:
        core:
            id: CrudKit\Bundle\Security\User\UserProvider
    firewalls:
        api:
            pattern: ^/api/
            stateless: true
            provider: core
            user_checker: CrudKit\Bundle\Security\User\UserChecker
            access_token:
                token_handler: CrudKit\Bundle\Security\Api\ApiTokenHandler
    access_control:
        - { path: '^/api/(login$|password/|account/register$)', roles: PUBLIC_ACCESS }
        - { path: ^/api/, roles: ROLE_USER }
```

Calls are authenticated by a token in the `Authorization: Bearer` header, never by a cookie. A front end served from another origin needs CORS headers, which your application adds (`nelmio/cors-bundle`, or the reverse proxy).

## Login and accounts

With `api.auth`. Bodies are JSON objects, errors are RFC 9457 problem details, and invalid fields come as `violations`.

| Call | Body | Answer |
|---|---|---|
| `POST /login` | `email` and `password`, `code`, or both | `token`, `expires_at` |
| `POST /password/forgot` | `email` | 202, whether the account exists or not |
| `POST /password/reset` | `token` (from the e-mail), `password` | 204 |
| `POST /account/register` | `email`, `locale` | 202, whether the address is taken or not |
| `GET /account` | | `id`, `email`, `locale`, `roles`, `two_factor`, `impersonated`, `backup_codes_left` |
| `PATCH /account` | `locale` | The account |
| `POST /account/password` | `current`, `password` | A new `token`: every other login ends |
| `POST /account/logout` | | 204 |
| `POST /account/sessions/close-others` | | 204 |
| `GET /account/tokens` | | Logins and personal tokens |
| `DELETE /account/tokens/{id}` | | 204 |
| `POST /account/two-factor/start` | `password` | `secret`, `provisioning_uri`, `qr_code` (data URI) |
| `POST /account/two-factor/enable` | `code` | `backup_codes`, shown once |
| `POST /account/two-factor/disable` | `code` | 204 |

Someone who signs up gives an address only, and chooses the password from the link they receive. An account is therefore always tied to an address its owner reads. Your front end needs one page for that link, the one of `password_reset.url`: it sends the token back with `POST /password/reset`.

Changing the password, the two-factor authentication or the tokens needs the token of a login. A personal token (`core:api-token:create`) is refused there.

### Two-factor authentication

With `crud_kit.encryption`, an account with two-factor authentication logs in with `{email, code}`, where the code comes from the app or is a backup code. With `{email, password}`, the answer is a 401 with `code_required: true`: ask for the code, then send the three fields. The login form of the back-office follows the same rules, in one field.

A code alone is one factor, and six digits are easier to guess than a good password. CrudKit allows 5 attempts per 15 minutes and 20 a day for each account, accepts each code once, and answers a wrong code like a wrong password. Without `encryption`, the password is always asked too, because the database would be enough to compute the codes. To ask for both with it as well:

```yaml
crud_kit:
    two_factor:
        require_password: true
```

## Administration

With `api.admin`, for whoever holds `core.security.manage` and the API role. The safeguards are those of the back-office: only a super admin makes another one or changes who manages security, and the last person able to do it is kept.

| Call | Body |
|---|---|
| `GET /security/permissions` | |
| `GET /security/roles`, `GET /security/roles/{id}` | |
| `POST /security/roles` | `code`, `label`, `parents`, `permissions` |
| `PATCH /security/roles/{id}` | `label`, `parents`, `permissions` |
| `PATCH /security/roles/{code}` | `permissions` of a role declared in the configuration |
| `DELETE /security/roles/{id}` | |
| `GET /security/users`, `GET /security/users/{id}` | |
| `POST /security/users` | `email`, `roles`: sends an invitation |
| `PATCH /security/users/{id}` | `roles`, `enabled` |
| `GET /audit_log`, `GET /audit_log/{id}` | Needs `audit_log.index` and `audit_log.show` |

`permissions` replaces the whole list; a field left out keeps its value.

## Impersonation

With `crud_kit.impersonation` and `api.auth`, `POST /impersonation/{id}` (`code`, when your policy asks for one) gives a second token, valid an hour, that acts as the user. `GET /account` then says `impersonated: true`: show it in your front end. `POST /account/logout` with that token ends the impersonation; the first token was never replaced. The rules are in [Impersonation](extending.md#impersonation).

## Vault

`crud_kit.vault` adds the calls of the end-to-end encryption under `/account/vault`. The encryption happens in your front end, with the module of the bundle: see [Vault](vault.md#without-the-back-office).

## Bulk actions

`POST /{resource}/bulk` with `{"action": "delete", "ids": ["..."]}`. The actions are those of the list in the back-office: `delete`, `edit` with the `values` of the `bulkEdit()` fields, and your `#[AsBulkAction]`. When one item is refused or invalid, nothing changes.

## What stays in the back-office

The widgets of the dashboard have no API: they hand their data to a Twig template. The theme and the menu are up to your front end. `GET /openapi.json` lists every call open to the caller.

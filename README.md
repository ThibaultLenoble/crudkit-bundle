# CrudKit

A secure, fast back-office for Symfony applications: users and authentication, generic CRUD pages, an optional JSON API per resource, and a light component library. You declare resources, CrudKit serves the pages.

- **Secure by default.** Every action goes through a voter, and no rule means access denied. CSRF on every form, state changes through POST only, whitelisted fields, sorts and filters. Strict CSP with nonces, rate-limited login and writes, refusal of breached passwords, optional two-factor authentication, an activity log.
- **Fast.** Lists select only their columns, with explicit joins and database pagination. No N+1 queries: tests count them. Resource definitions are compiled into the container, with no reflection on the request path. No JS framework and no build step: AssetMapper, plus a few lines of script.
- **Overridable, not a framework.** Extend the generic controller, replace a service, override a template, or declare an extension with a PHP attribute. See [the extension guide](docs/extending.md).

Requirements: PHP 8.5, Symfony 8.2, Doctrine ORM 3. The UI ships in English and French.

## Installation

```bash
composer require crudkit/crudkit-bundle
```

### 1. The user entity

Extend the core user. It brings the e-mail, password, roles, active flag, locale, two-factor secret and session stamp.

```php
// src/Entity/User.php
namespace App\Entity;

use CrudKit\Bundle\Entity\User\AbstractUser;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'app_user')]
class User extends AbstractUser
{
}
```

### 2. Configuration

```yaml
# config/packages/crud_kit.yaml
crud_kit:
    user_class: App\Entity\User
    brand:
        name: My back-office
        color: '#0f766e'
    password_reset:          # "Forgot your password?" and invitations, by e-mail
        from_email: no-reply@example.com
    # two_factor: ~          # TOTP app and backup codes (needs scheb/2fa-bundle registered)
```

```yaml
# config/routes/crud_kit.yaml
crud_kit:
    resource: '@CrudKitBundle/config/routes.php'
```

Every option, with its default, is listed by `bin/console config:dump-reference crud_kit`. The main ones:

| Option | Default | |
|---|---|---|
| `route_prefix` | `/admin` | URL prefix of the back-office |
| `admin.enabled` | `true` | `false` removes every route of the back-office: see [Without the back-office](docs/headless.md) |
| `password_reset.url` | | Page of your front end the e-mails link to, with `{token}` |
| `password_reset.lifetime` | `3600` | Validity of a reset link, in seconds |
| `dashboard.menu_tiles` | `true` | `false` keeps only the widgets on the dashboard, without a tile per menu entry |
| `api.prefix` | `{route_prefix}/api` | URL prefix of the API |
| `api.role` | `ROLE_API` | Role needed for any API call |
| `api.admin` | `false` | Roles, permissions, users and activity log through the API |
| `api.auth` | disabled | Login, password reset, registration and account through the API: see [Without the back-office](docs/headless.md) |
| `impersonation` | disabled | Use the account of another user, from the back-office or the API: see [Impersonation](docs/extending.md#impersonation) |
| `vault` | disabled | End-to-end encryption: `#[Sealed]` values that only their author, and the people they allow, can read: see [Vault](docs/vault.md) |
| `encryption` | disabled | Encrypt the addresses and two-factor secrets of the users, and take personal data out of the activity log and the sessions: see [Encryption](docs/encryption.md) |
| `two_factor.require_password` | `true` without `encryption`, `false` with it | Whether an account with two-factor authentication logs in with its password and a code, or with a code alone. Without `encryption` the secrets are in clear in the database, and whoever reads it can compute the codes |
| `api.rate_limit` | `600` | API requests per minute and per user |
| `security_headers.csp` | | Sources added to the policy, per directive |
| `security_headers.hsts_max_age` | one year | `0` disables HSTS |

### 3. Security

A bundle cannot write your firewall. Here is the configuration CrudKit expects (adapt `^/admin` if you changed `route_prefix`):

```yaml
# config/packages/security.yaml
security:
    providers:
        core:
            id: CrudKit\Bundle\Security\User\UserProvider
    firewalls:
        dev:
            pattern: ^/(_profiler|_wdt|assets)/
            security: false
        api:                                  # only with resources declared ->api()
            pattern: ^/admin/api/
            stateless: true
            provider: core
            user_checker: CrudKit\Bundle\Security\User\UserChecker
            access_token:
                token_handler: CrudKit\Bundle\Security\Api\ApiTokenHandler
        main:
            lazy: true
            provider: core
            user_checker: CrudKit\Bundle\Security\User\UserChecker
            form_login:
                login_path: core_login
                check_path: core_login
                default_target_path: core_home
                enable_csrf: true
            login_throttling:
                max_attempts: 5
                interval: '15 minutes'
            logout:
                path: core_logout
                target: core_login
                enable_csrf: true
            two_factor:                       # only with crud_kit.two_factor
                auth_form_path: core_2fa_login
                check_path: core_2fa_check
                enable_csrf: true
    access_control:
        - { path: ^/admin/(login$|password/), roles: PUBLIC_ACCESS }
        - { path: ^/admin/impersonation/exit$, roles: IS_IMPERSONATOR }   # only with crud_kit.impersonation
        - { path: ^/admin/2fa, roles: IS_AUTHENTICATED_2FA_IN_PROGRESS }
        - { path: ^/admin/api/, roles: ROLE_API }
        - { path: ^/admin, roles: ROLE_ADMIN }
```

### 4. Database and first user

CrudKit names columns in snake_case (`created_at`), Doctrine's `underscore_number_aware` strategy, unless your configuration chooses another one.

```bash
bin/console make:migration && bin/console doctrine:migrations:migrate
bin/console core:user:create admin@example.com --role=ROLE_SUPER_ADMIN
```

Open `/admin`. A super admin manages the roles, their permissions and the users from the Administration menu.

## A resource

A resource is an entity with its pages: list, detail, form, deletion, and the API if you want it. The maker writes the entity, the form, the definition, a functional test and the translations:

```bash
bin/console make:core:resource Product \
    -f name:string:120 -f price:decimal -f active:boolean -f category:relation:Category.name \
    --sortable=name,price --search=name --filter=active,category --api
```

The definition is a plain class, compiled into the container:

```php
// src/Resource/ProductResource.php
final class ProductResource implements ResourceInterface
{
    public static function definition(): ResourceDefinition
    {
        return ResourceDefinition::create('product', Product::class)   // role: ROLE_ADMIN
            ->form(ProductType::class)
            ->listField('name')
            ->listField('price')
            ->listField('category.name')                               // one explicit join
            ->showField('name')
            ->showField('price')
            ->role(Action::Delete, 'ROLE_SUPER_ADMIN')
            ->bulkEdit('active', 'category')                           // edit many at once
            ->api()                                                    // JSON API and OpenAPI document
            ->menu('catalog', order: 10, icon: 'box');
    }
}
```

Sorting, search and filters are declared on the entity. Each sorted or filtered column needs an index; for the search, see [Large tables](docs/extending.md#large-tables):

```php
#[ORM\Index(fields: ['name'])]
class Product
{
    #[ORM\Column(length: 120)]
    #[Sortable(default: 'asc')]
    #[Searchable]
    private ?string $name = null;

    #[ORM\ManyToOne]
    #[Filter(path: 'name')]                 // a select with autocompletion
    private ?Category $category = null;

    #[ORM\Column(enumType: Status::class)]
    #[Filter(multiple: true)]               // several statuses at once, as tags
    private Status $status = Status::Draft;
}
```

`multiple: true` lets the user pick several values of a choice (an enum) or of an association, shown as tags with a search; the list keeps the items matching any of them. With `path`, the items are searched on the server as one types. It means nothing to the other filters, and the build refuses it there. In a definition: `->filter('status', 'choice', options: ['enum' => Status::class, 'multiple' => true])`.

The list shows the search, then one pill per filter: the first four declared, or those of `->primaryFilters('category', 'price')` in that order. The other filters wait behind "+ N more", and a filter in use always joins the row.

Other definition methods: `actions()` (enabled actions), `search()`/`searchField()`, `filter()`, `sortBy()`, `perPage()`, `redirectAfter()`, `controller()`, `template()`, `autocomplete()`, `audit(false)`. Each one is documented in `ResourceDefinition`.

## Commands

| Command | |
|---|---|
| `core:user:create EMAIL --role=ROLE_ADMIN` | Create a user (password asked hidden, or `--password-stdin`) |
| `core:user:invite EMAIL --role=ROLE_ADMIN` | Create a user without a password, and e-mail a link to choose it |
| `core:api-token:create EMAIL --name="ERP sync" --days=90` | Create a personal API token, shown once |
| `core:audit:purge --older-than=365` | Delete old lines of the activity log |
| `core:audit:anonymize` | Remove the personal data from the activity log, for good |
| `core:encryption:index-key`, `core:encryption:encrypt-existing` | See [Encryption](docs/encryption.md) |
| `make:core:resource CLASS` | Generate a resource |

## Before going live

- Set `framework.router.default_uri` to the address of the site, or `framework.trusted_hosts` when it has several. The links of the e-mails are built from it: without either, sending one fails rather than trust the request.
- Behind a proxy, set `framework.trusted_proxies`. Without it every visitor has the address of the proxy, so one of them can use up the login attempts of all, and HTTPS is not detected.
- Serve HTTPS only. HSTS is sent for a year, subdomains included: set `security_headers.hsts_max_age` to `0` until they all have HTTPS.
- Turn `encryption` on: the two-factor secrets and the addresses are in clear in the database otherwise. Do not set `two_factor.require_password` to `false` without it. For sensitive data, set it to `true` as well.
- With several servers, share `cache.app` and `lock` between them (Redis, say): the attempts are counted there.
- Keep `APP_SECRET` and the master key out of the repository, and `APP_DEBUG` off.
- A list shows every item of the resource to whoever may list it. When people must only see their own, put `#[Owner]` on the entity: see [Items that belong to someone](docs/extending.md#items-that-belong-to-someone).
- Run `composer audit` regularly.

## Going further

- [Vault](docs/vault.md): end-to-end encryption, letting someone read, what it does not protect from.
- [After an intrusion](docs/incident.md): what to do and in which order, changing every key.
- [Encryption](docs/encryption.md): what it protects, the key, an application that already has data.
- [Extension guide](docs/extending.md): attributes, overriding templates and services, slots, dashboard, bulk actions, filter types, permissions.

## Licence

MIT

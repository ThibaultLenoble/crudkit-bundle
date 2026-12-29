# CLAUDE.md

This file provides guidance to Claude Code (claude.ai/code) when working with code in this repository.

`crudkit/crudkit-bundle` (namespace `CrudKit\Bundle`) is a Symfony 8.2 / PHP 8.5 bundle that gives applications a secure, overridable CRUD base: users and auth, generic CRUD controllers, an optional JSON API per resource, a `make:core:resource` maker, and a custom CSS component library.

## Plan and progress

`docs/PLAN.md` holds the plan, the decisions and the progress checklist. Read it instead of re-deriving context. Update its checklist when a task is done, and detail the next step there before starting it. Commit in small, separate commits (one logical change each), on one branch per step, merged through a GitLab merge request.

## Commands

Everything runs in Docker. Never run `php` or `composer` on the host (the host PHP is broken anyway).

The commands are [just](https://just.systems) recipes (`justfile`); `just` lists them. Arguments follow the recipe.

- `just init`: first setup (`.env` from `.env.example`, ports, images, dependencies)
- `just up` / `just down` / `just shell`
- `just qa`: every check the CI runs (lint, cs, phpcs, rector, phpstan, test, audit). It must pass before every commit.
- `just test`, `just test-unit`, `just test-functional`. One test: `just test --filter=BundleConfigurationTest`.
- `just test-js`: tests of the encryption of the vault, with Node
- `just fix`: Rector, then PHP-CS-Fixer
- `just phpstan`, `just rector`, `just cs`, `just phpcs`, `just coverage`
- `just composer require foo/bar`: bundle dependencies
- `just console …`: console of the tests kernel (`debug:router`, `debug:container`…).

## Layout

- `src/` has one folder per kind of class (`Controller/`, `Entity/`, `Form/`, `Command/`, `DependencyInjection/`, `EventListener/`, `Security/`, `Twig/`, `Routing/`, `Validator/`), each split by feature: `Resource` (CRUD, lists, filters, autocompletion), `Api`, `User` (accounts, login, password, 2FA), `Access` (roles and permissions), `Ui` (home, theme, menu, slots, form layout), `Http` (CSP, headers). Business code stays in its feature folder (`Resource/`, `Api/`, `User/`, `Access/`, `Ui/Menu`, `Ui/Slot`, `Maker/`). Tests follow the same split.
- The repository root is the bundle: `src/`, `config/` (`definition.php` is the config tree, `services.php` the services, both PHP), `templates/`, `translations/`.
- Routes: `CoreRouteLoader` decides what exists, from the configuration (back-office, API, `api.auth`, `api.admin`). The pages of the core are in `config/routes/admin.php`, its API controllers extend `AbstractApiController`. A feature of the back-office gets its API call too, documented in `docs/headless.md` and in `CoreApiPaths` (OpenAPI).
- `tests/App/` is a minimal host kernel (`Tests\App\Kernel`, config in `tests/App/config/packages/*.php`) used by the functional tests. `tests/console` is its console, used by `just lint`. Tests use the `<db>_test` database (`dbname_suffix`). The `test_headless` environment has no back-office and serves the API under `/api`. `TEST_TOKEN` gives a run its own database and cache, to run several at the same time.
- Symfony generates `config/reference.php` and `config/schema.json` in the tests kernel. They are git-ignored and excluded from every tool. Never import them.

## Non-negotiable principles

### Security first
- Deny by default. Every CRUD and API action goes through a voter. No rule means access denied.
- CSRF on every form. State changes only through POST (or the matching API verb), never GET.
- Forms and API payloads use explicit field whitelists (no mass assignment). Sort and filter fields come from a whitelist too, never straight from the request into DQL.
- Validate every input with Validator constraints. Use parameterized queries only, never concatenated DQL or SQL.
- Never use `|raw` on user data, and never turn off Twig autoescaping.
- Strict CSP with nonces (no inline script or style), plus security headers and Secure / HttpOnly / SameSite cookies.
- Rate-limit login, password reset and writes.
- Forbidden functions (enforced by PHPCS): `eval`, `exec` and friends, `unserialize`, `extract`, `md5`/`sha1`, `rand`/`mt_rand`/`uniqid` (use `random_bytes`/`random_int`), debug dumps.
- Every security rule has a test proving it: the forbidden request is refused, not only that the allowed one works.

### Performance is a feature
- No N+1 queries. List pages select only the displayed columns, with explicit joins. Functional tests assert the number of SQL queries per page.
- Paginate in the database. Every sortable or filterable column gets an index.
- No runtime reflection or attribute reading on the request path. Resource definitions are compiled into the container.
- Light front end: no JS framework, no build step, Turbo and Stimulus only where needed.

### Quality
- PHPStan level 10 with strict-rules, no baseline. A local `@phpstan-ignore` needs a written reason. Prefer fixing the types.
- PHPUnit assertions are called statically (`self::assertSame`). Rector's `PreferPHPUnitThisCallRector` is skipped for that reason.
- PHPUnit fails on warnings, notices, deprecations and risky tests.
- A feature is done when it has tests that use it the way a caller would: an HTTP request for a controller, a service call for a service.

## Architecture rules

- Overridable, but not a framework of its own. Extension points: inherit the generic controller, replace a single service (`#[AsAlias]`, decoration), override templates in `templates/bundles/CrudKitBundle/`. No event soup, and no option without a real use case.
- Keep the core generic. Nothing in it may be specific to one application.
- Use Symfony features (attributes, autowiring, Form, Validator, Serializer, Security voters, RateLimiter) before writing infrastructure.
- PHP attributes first. Wire services with Symfony's own (`#[AsCommand]`, `#[Route]`, `#[AsDecorator]`, `#[AsAlias]`, `#[Autowire]`, `#[Target]`, `#[AutoconfigureTag]`, `#[AsEventListener]`, `#[AsDoctrineListener]`, `#[AsTwigFunction]`…) rather than config files. The bundle's own extension points are declared with attributes too (`#[AsMenuItem]`…). They are read at compile time (autoconfiguration, compiler passes), never on the request path.
- Find a user by address with `UserLookup`, never `findOneBy(['email' => …])`: the column may be encrypted (`docs/encryption.md`). `getUserIdentifier()` is the id. Anything new that stores or logs an address, a name or an IP must respect `crud_kit.encryption`.
- Every query on the items of a resource goes through `ItemOwnership::restrict()` (or `canRead()` / `canChange()` for a loaded one): an entity with an `#[Owner]` is seen by its owner only, super admin included.
- Ask for the password or a code again with `IdentityCheck` (limited attempts), send what may reveal an account with `AfterResponse`, build e-mail links with `PasswordLink`, never from the request host. See `docs/security-audit.md`.
- A `#[Sealed]` value (`docs/vault.md`) is encrypted by the browser. The server never receives a passphrase, a recovery code or a key in clear: no feature may ask for one, and only the owner can let someone read. `assets/scripts/vault/crypto.js` and `VaultManager` go together (`just test-js`).
- Database names are snake_case (`created_at`), never camelCase. The bundle prepends Doctrine's `underscore_number_aware` naming strategy. Never write an explicit camelCase column name, and turn renames into `RENAME COLUMN` in migrations, never a drop and add.
- `readonly` is for DTOs and value objects, not for services that might become lazy.
- Code, comments and translation keys are in English. The UI ships English (default) and French translations.

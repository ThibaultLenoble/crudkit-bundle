# Changelog

Every notable change of `crudkit/crudkit-bundle`. The format follows [Keep a Changelog](https://keepachangelog.com/en/1.1.0/) and the versions follow [Semantic Versioning](https://semver.org/). Before 2.0, a minor version could break compatibility: each break is listed here.

## [Unreleased]

## [2.3.0] - 2026-12-30

### Added

- Tones that say what an action does, the same on a button (`<twig:CrudKit:Button variant="…">`), a row action (`c-icon-button--…`) and an entry of a menu (`c-menu__link--…`): `danger` deletes or ends the session, `warning` closes or asks for attention, `success` opens, `info` edits or goes to see. The text has the colour at rest, the background under the mouse, the finger or the keyboard.
- *Lock my vault* in the menu of the user, while the vault is unlocked. Icons `lock` and `unlock`.

### Changed

- The actions of the back-office use these tones: log out, lock and unlock the vault, end an impersonation, edit, manage. `danger` has no background at rest any more.

## [2.2.0] - 2026-12-30

### Added

- `--core-speed-move`: how long what moves takes (`--core-speed` is for the colours). Both are at zero with `prefers-reduced-motion`.

### Changed

- Softer motion in the back-office: buttons sink when pressed, and dialogs, the menu, the panel of the user and the filters fade in and out. The shared rules are in `components/motion.css`, the default of `--core-speed` and `--core-ease` changes.

## [2.1.0] - 2026-12-29

### Added

- *Renew my vault*: new pair, new keys, new passphrase and new recovery code, then every value is sealed again by the browser. In the back-office, and in the API with `POST /account/vault/renew` and `/account/vault/reseal`. `crypto.js` gets `renewVault()` and `reseal()`.
- `core:encryption:rotate-key` encrypts every `#[Encrypted]` value and the addresses again with a new master key.
- `core:user:close-sessions` ends every session, API token and reset link, and with `--forget-credentials` forgets the passwords and the two-factor secrets.
- [docs/incident.md](docs/incident.md): what to do after an intrusion, in which order.

### Fixed

- Giving an access again to someone whose access had ended changes the key first, as sealing a value does.
- `core:encryption:encrypt-existing` locks the rows it reads: a value saved meanwhile by the application is no longer lost.

## [2.0.1] - 2026-12-29

### Changed

- `make:core:resource` no longer indexes the searched fields: a plain index does not serve a search. See "Large tables" in the extension guide for the ones that do.

## [2.0.0] - 2026-12-29

Update from 0.1 in this order:

1. Set `framework.router.default_uri`, or `framework.trusted_hosts`: no reset or invitation e-mail leaves without one of them.
2. Replace `getUserIdentifier()` with `getEmail()` wherever you show the address, and pass the token of the actor to `SecurityManager::saveRole()` and `deleteRole()`.
3. Generate the migration, read it, run it: new tables `core_vault`, `core_vault_reader` and `core_vault_key`, new columns in `core_api_token`, `core_audit_log` and the table of the users.
4. Everyone logs in once more. Whoever has two-factor authentication should turn it off and on, for longer backup codes.
5. Go through [Before going live](README.md#before-going-live).

### Added

- `crud_kit.admin.enabled`: `false` removes every route of the back-office, for an API only or a front end of your own.
- `crud_kit.api.prefix`: the API no longer has to live under the back-office. Adapt the firewall and the `access_control` rules when you change it.
- `crud_kit.password_reset.url`: the page of your front end that the reset and invitation e-mails link to. Required without the back-office.
- `crud_kit.api.auth`: login, logout, password reset, registration (`api.auth.registration`) and account of the user (language, password, tokens, two-factor authentication) through the API. Disabled by default. **Migration needed**: `core_api_token` gets a `login` column (boolean, `false` by default).
- `crud_kit.two_factor.require_password`.
- `crud_kit.api.admin`: roles, permissions, users, invitations and activity log through the API, for whoever holds `core.security.manage`. Disabled by default.
- Bulk actions through the API, `POST /{resource}/bulk`, for the resources with an API that have some. The right is checked on every item.
- The OpenAPI document describes the calls of the core that are enabled and that the caller may use.
- `crud_kit.impersonation`: use the account of another user, from their page in the back-office or with `POST /impersonation/{id}` in the API. Disabled by default, given by the permission `core.user.impersonate` (super admins only at first). The application can ask for the consent of the user with `ImpersonationPolicyInterface`.
- Activity log: `acting_as`, the account used during an impersonation; the author stays the real person. **Migration needed**: `core_audit_log.acting_as` and `core_api_token.impersonator_id`, both nullable.
- `crud_kit.encryption`: the address and the two-factor secret of the users are encrypted in the database, and the activity log and the sessions hold no personal data. Disabled by default, built on the KeyManagement component of Symfony, which is still experimental. See [docs/encryption.md](docs/encryption.md). Commands `core:encryption:index-key`, `core:encryption:encrypt-existing` and `core:audit:anonymize`.
- `UserLookup::byEmail()` finds a user by address, encrypted or not.
- `crud_kit.vault`: end-to-end encryption. A `#[Sealed]` property (form field `SealedType`) is encrypted in the browser of its author; only they, and the people they allow with a reader code, can read it. In the back-office and the API. Disabled by default. **Migration needed**: tables `core_vault`, `core_vault_reader` and `core_vault_key`. See [docs/vault.md](docs/vault.md), limits included.
- `#[Owner]`, on the association of an entity to a user: each person only sees and changes their own items, in the lists, the pages, the API, the autocompletion and the choices of the forms, whatever their role. Those they let read their vault see them too, in reading only. The activity log keeps no name nor value of these items.
- A resource that searches, sorts or filters an `#[Encrypted]` or `#[Sealed]` property fails the build. The activity log says that such a property changed, without its value.

### Changed

- **Break**: `AbstractUser::getUserIdentifier()` returns the id, no longer the address, which Symfony wrote in its logs, sessions and caches. Use `getEmail()` to show the address (`app.user.email` in Twig). Login by address is unchanged.
- **Break**: the session no longer holds the fields your application adds to the user. They are read from the database on each request, as before. Everyone is logged out once by the update.
- The name `impersonation` is reserved: a resource can no longer be called that.
- **Two-factor authentication: with `crud_kit.encryption`, a code replaces the password.** An account that turned it on logs in with its e-mail and a code from the app (or a backup code). The password alone still never opens it: it leads to the code. Set `crud_kit.two_factor.require_password: true` to keep asking for both; a code alone is a single, weaker factor. Without `encryption` both are asked, as before: the secrets are in clear in the database, and whoever reads it could compute the codes. `false` accepts that risk.
- Closing the other sessions of an account, or changing its password, also ends its logins through the API. Personal tokens are kept.

- API: a field that holds a list (a JSON column) is returned as is. It was `null`.

### Security

- Password reset links no longer take their host from the request: a forged `Host` header sent the token to someone else's site. **Break**: set `framework.router.default_uri` (the Symfony recipe does, with `DEFAULT_URI`) or `framework.trusted_hosts`, or no reset or invitation e-mail leaves.
- Turning two-factor authentication on in the back-office asks for the password. An open session was enough to take the account over.
- A role that includes `ROLE_SUPER_ADMIN` is given, edited and deleted by a super admin only. **Break**: `SecurityManager::saveRole()` and `deleteRole()` take the token of the actor.
- Only a super admin gives the permission `core.user.impersonate`.
- The current password and the code that turns two-factor authentication off are limited to 5 attempts in 15 minutes in the back-office, as in the API.
- Password reset and registration e-mails leave after the response: its delay told which addresses have an account.
- Roles and permissions are read again from the database at least every minute, for applications on several servers.
- A two-factor code is accepted once at the second step too. Changing two-factor authentication ends the logins of the API.
- Backup codes have 16 characters. The former ones still work: turn two-factor authentication off and on to replace them.
- Limits by client count an IPv6 /64 network as one. A failed login whose identifier is not an address is logged without it.
- `egulias/email-validator` 4.0.7 at least: 4.0.5 and older allow SMTP command injection through a crafted address (GHSA-gqww-hx7q-rvqm) and slow validation of long ones (GHSA-8fc8-4g95-gg3h).

### Fixed

- Activity log: a `#[Sensitive]` to-many association is masked. The names of its items were written.
- A call to the API no longer opens a session for a user who chose a language.

## [0.1.7] - 2026-12-24

### Fixed

- Tags field: in the panel of a filter, the list of suggestions opened inside the field instead of under it, and the field turned into an oval once its tags took two lines. The list now sits outside the frame, and the frame is as round as a one-line field.
- Filter bar: once filled, the pills wrapped one by one with the rest of the bar, which could leave "Clear all" alone on a line or break the row among the filters. The pills are now a group of their own that wraps between the search and "Clear all". A copy of `crud/_filters.html.twig` in an application should put its pills in `<div class="c-filters__pills">` too.

## [0.1.6] - 2026-12-24

### Changed

- The roles of a user, on their page in the back-office, are chosen as tags with a search instead of a list of checkboxes.

## [0.1.5] - 2026-12-24

### Added

- `multiple` option of `#[Filter]` (and `'multiple' => true` in the options of `filter()`): a choice or an association filter takes several values at once, chosen as tags with a search; with `path`, the items are searched on the server. The filter of the actions of the activity log uses it.

### Fixed

- In debug, a change of `#[Filter]`, `#[Sortable]`, `#[Searchable]` or `#[Sensitive]` on an entity rebuilds the container. These attributes sit on private properties, which the container did not watch: the change waited for a `cache:clear`, and a field just marked sensitive could reach the activity log unmasked.

## [0.1.4] - 2026-12-24

### Fixed

- The text of a modal opened from a row of a table wraps. It stayed on one line and overflowed the modal.

## [0.1.3] - 2026-12-24

### Changed

- The search of the tags field and the in-page search of the autocomplete field ignore accents and find the items holding every word typed: "leger mart" finds "Martin Léger".

### Fixed

- The `attr` of a tags field win over those of the theme: `data-placeholder` sets the text of the search, and `data-core-tags: false` keeps the plain select. The placeholder was always "Add…".

## [0.1.2] - 2026-12-23

### Added

- Choice fields with several choices in a select (`multiple`, not `expanded`) are shown as tags with a search, like the autocomplete field.
- `column` option of `SectionType`: `side` puts a section in a right column (4 of 12), the others stay in the main column (8 of 12), and each column stacks its own sections.

### Fixed

- `security_headers.csp` accepts its directives. Every one with a hyphen (`img-src`, `style-src`…) was refused as unknown.
- The roles, users, account, theme and API documentation pages stay under `route_prefix` in an application that imports `routing.controllers`, as the `config/routes.yaml` of Symfony does. They were at `/security/…`, `/account`, `/theme` and `/api-docs`, outside an `access_control` rule on `^/admin`. Their own access checks applied.

## [0.1.1] - 2026-12-23

### Added

- `dashboard.menu_tiles` option: `false` hides the tile of each menu entry on the dashboard, which keeps its widgets and slots. The menu does not change.

## [0.1.0] - 2026-12-23

First public version. Requires PHP 8.5, Symfony 8.2 and Doctrine ORM 3.

### Added

- **Users and authentication**: an abstract user entity to extend, form login with rate limiting, password reset by e-mail, invitations, refusal of breached passwords, optional two-factor authentication (TOTP and backup codes), an account page (language, password, sessions, API tokens). Console commands to create and invite users.
- **Roles and permissions**: managed in the back-office one role at a time, on top of the roles of the configuration. Every CRUD and API action goes through a voter, and no rule means access denied.
- **Resources**: one definition per entity, compiled into the container, gives the list, show, new, edit and delete pages. Sort, search and filters (text, number and date ranges, boolean, entity, autocomplete, custom types) declared with attributes, the primary filters chosen per resource. Bulk delete and bulk edit of chosen fields, custom bulk actions. Templates, controller and services can be overridden.
- **JSON API**: optional per resource, with personal tokens, rate limiting, explicit field whitelists and a generated OpenAPI document.
- **Activity log**: creations, changes, deletions and logins, with masked sensitive fields and a purge command.
- **Interface**: light and dark themes, a rail menu declared with attributes, a dashboard of widgets, slots to add content to the pages, a component library in plain CSS with no build step. English and French.
- **Maker**: `make:core:resource` generates the entity, form, definition, translations and a functional test, with extensible generators and overridable skeletons.
- **Security headers**: strict CSP with nonces, secure cookies and the usual headers.
- **Symfony Flex recipe** in `recipe/`, to submit to symfony/recipes-contrib.

[Unreleased]: https://github.com/ThibaultLenoble/crudkit-bundle/compare/v2.2.0...HEAD
[2.3.0]: https://github.com/ThibaultLenoble/crudkit-bundle/compare/v2.2.0...v2.3.0
[2.2.0]: https://github.com/ThibaultLenoble/crudkit-bundle/compare/v2.1.0...v2.2.0
[2.1.0]: https://github.com/ThibaultLenoble/crudkit-bundle/compare/v2.0.1...v2.1.0
[2.0.1]: https://github.com/ThibaultLenoble/crudkit-bundle/compare/v2.0.0...v2.0.1
[2.0.0]: https://github.com/ThibaultLenoble/crudkit-bundle/compare/v0.1.7...v2.0.0
[0.1.7]: https://github.com/ThibaultLenoble/crudkit-bundle/compare/v0.1.6...v0.1.7
[0.1.6]: https://github.com/ThibaultLenoble/crudkit-bundle/compare/v0.1.5...v0.1.6
[0.1.5]: https://github.com/ThibaultLenoble/crudkit-bundle/compare/v0.1.4...v0.1.5
[0.1.4]: https://github.com/ThibaultLenoble/crudkit-bundle/compare/v0.1.3...v0.1.4
[0.1.3]: https://github.com/ThibaultLenoble/crudkit-bundle/compare/v0.1.2...v0.1.3
[0.1.2]: https://github.com/ThibaultLenoble/crudkit-bundle/compare/v0.1.1...v0.1.2
[0.1.1]: https://github.com/ThibaultLenoble/crudkit-bundle/compare/v0.1.0...v0.1.1
[0.1.0]: https://github.com/ThibaultLenoble/crudkit-bundle/releases/tag/v0.1.0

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
        - { path: ^/api/, roles: ROLE_USER }
```

Calls are authenticated by a token in the `Authorization: Bearer` header, never by a cookie. A front end served from another origin needs CORS headers, which your application adds (`nelmio/cors-bundle`, or the reverse proxy).

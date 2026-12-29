# Everything runs inside the app container: never PHP or Composer on the host.
# Commands run at the repository root (the bundle). `just` lists the recipes.
# Arguments follow the recipe: `just test --filter=MyTest`.

set positional-arguments

override := "docker/compose/dev/docker-compose-override.yml"
dc := "docker compose --project-directory . --env-file .env -f docker/compose/dev/docker-compose.yml" + if path_exists(override) == "true" { " -f " + override } else { "" }

# In the CI (GitLab sets CI=true) the job container already is the PHP environment
exec := if env("CI", "") == "true" { "" } else { dc + " exec --user www-data app" }
bin := exec + " php vendor/bin"
project := `grep -E '^COMPOSE_PROJECT_NAME=' .env 2>/dev/null | tail -n1 | cut -d= -f2 | tr -d '\r' || true`

[private]
default:
    @{{ just_executable() }} --list --unsorted

# First setup: .env, ports, images, dependencies
[group('containers')]
init:
    #!/usr/bin/env bash
    set -euo pipefail
    if [ ! -f .env ]; then
        sed -e "s/^USER_ID=.*/USER_ID=$(id -u)/" -e "s/^GROUP_ID=.*/GROUP_ID=$(id -g)/" .env.example > .env
        echo ".env created from .env.example"
    fi
    # A new just reads the .env that may just have been created
    {{ just_executable() }} ports
    {{ dc }} up -d --build --wait
    {{ just_executable() }} install
    {{ just_executable() }} up

# Derive a unique host port for PostgreSQL from COMPOSE_PROJECT_NAME
[group('containers')]
ports:
    #!/usr/bin/env bash
    set -euo pipefail
    project="$(grep -E '^COMPOSE_PROJECT_NAME=' .env | tail -n1 | cut -d= -f2 | tr -d '\r')"
    port=$((15000 + $(printf '%s' "$project" | cksum | awk '{print $1 % 200}')))
    sed -i.bak -e "s/^DB_HOST_PORT=.*/DB_HOST_PORT=$port/" .env && rm -f .env.bak
    echo "DB_HOST_PORT=$port"

# Start the containers
[group('containers')]
up:
    {{ dc }} up -d
    @echo "Adminer: https://{{ project }}-adminer.dev.localhost"

# Stop the containers
[group('containers')]
down:
    {{ dc }} down

# Restart the containers
[group('containers')]
restart:
    {{ dc }} restart

# Rebuild the images and restart
[group('containers')]
rebuild:
    {{ dc }} build --pull
    {{ dc }} up -d --force-recreate

# Stop the containers and delete their volumes (database included)
[group('containers')]
destroy:
    {{ dc }} down -v --remove-orphans

# Follow the logs of a service
[group('containers')]
logs service="app":
    {{ dc }} logs -f "$1"

# Shell in the app container
[group('containers')]
shell:
    {{ dc }} exec --user www-data app bash

# Install the bundle dependencies
[group('dependencies')]
install:
    {{ exec }} composer install

# Update the bundle dependencies
[group('dependencies')]
update:
    {{ exec }} composer update

# Composer at the bundle root: just composer require foo/bar
[group('dependencies')]
composer *args:
    {{ exec }} composer "$@"

# Console of the tests kernel: just console debug:router
[group('dependencies')]
console *args:
    {{ exec }} php tests/console "$@"

# All the tests: just test --filter=MyTest
[group('checks')]
test *args:
    {{ bin }}/phpunit "$@"

# Unit tests only
[group('checks')]
test-unit *args:
    {{ bin }}/phpunit --testsuite=unit "$@"

# Functional tests only (tests kernel + PostgreSQL)
[group('checks')]
test-functional *args:
    {{ bin }}/phpunit --testsuite=functional "$@"

# A fresh container, so that the code run at compile time (bundle, extension, passes) is measured
[doc('Tests with HTML coverage in var/coverage')]
[group('checks')]
coverage:
    {{ exec }} rm -rf var/tests/cache
    {{ exec }} php -d pcov.enabled=1 vendor/bin/phpunit --coverage-html=var/coverage --coverage-text

# PHPStan level 10
[group('checks')]
phpstan:
    {{ bin }}/phpstan analyse --memory-limit=1G

# Rector, dry run
[group('checks')]
rector:
    {{ bin }}/rector --dry-run

# PHP-CS-Fixer, dry run
[group('checks')]
cs:
    {{ bin }}/php-cs-fixer fix --dry-run --diff

# PHP_CodeSniffer (PSR-12 safety net)
[group('checks')]
phpcs:
    {{ bin }}/phpcs

# Composer validation, YAML, Twig and the tests container
[group('checks')]
lint:
    {{ exec }} composer validate --strict
    {{ exec }} php tests/console lint:yaml config translations --parse-tags
    {{ exec }} php tests/console lint:twig templates
    {{ exec }} php tests/console lint:container

# Known vulnerabilities in the dependencies
[group('checks')]
audit:
    {{ exec }} composer audit

# Encryption of the vault, in the browser code (the CI runs it in a job of its own, with a Node image)
[group('checks')]
test-js:
    {{ if env("CI", "") == "true" { "true" } else { "docker run --rm --network none -v \"$PWD\":/app:ro -w /app node:24-alpine node --test 'tests/js/*.test.mjs'" } }}

# Every check, as the CI does
[group('checks')]
qa: lint cs phpcs rector phpstan test test-js audit

# Rector, apply
[group('fixes')]
rector-fix:
    {{ bin }}/rector

# PHP-CS-Fixer, apply
[group('fixes')]
cs-fix:
    {{ bin }}/php-cs-fixer fix

# Rector then PHP-CS-Fixer
[group('fixes')]
fix: rector-fix cs-fix

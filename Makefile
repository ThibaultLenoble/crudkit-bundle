# Everything runs inside the app container: never PHP or Composer on the host.
# Bundle commands run at the repository root, demo app commands in demo/.

DC = docker compose --project-directory . --env-file .env -f docker/compose/dev/docker-compose.yml
ifneq ("$(wildcard docker/compose/dev/docker-compose-override.yml)","")
	DC += -f docker/compose/dev/docker-compose-override.yml
endif

# In the CI (GitLab sets CI=true) the job container already is the PHP environment
ifeq ($(CI),true)
	EXEC      =
	EXEC_DEMO = cd demo &&
else
	EXEC      = $(DC) exec --user www-data app
	EXEC_DEMO = $(DC) exec --user www-data --workdir /var/www/core/demo app
endif
COMPOSER  = $(EXEC) composer
DEMO      = $(EXEC_DEMO) php bin/console
BIN       = $(EXEC) php vendor/bin

COMPOSE_PROJECT_NAME := $(shell sh -c "grep -E '^COMPOSE_PROJECT_NAME=' .env 2>/dev/null | tail -n1 | cut -d '=' -f2 | tr -d '\r'")

.DEFAULT_GOAL := help
.PHONY: help init ports up down restart rebuild destroy logs shell install update composer console \
	demo-install demo-update demo-test demo-fixtures demo-reset test test-unit test-functional coverage phpstan rector rector-fix cs cs-fix \
	phpcs lint audit qa fix

help: ## Show this help
	@grep -hE '^[a-zA-Z_-]+:.*?## .*$$' $(MAKEFILE_LIST) | awk 'BEGIN {FS = ":.*?## "}; {printf "  \033[36m%-16s\033[0m %s\n", $$1, $$2}'

# -----------------------------------------------------------------------------
# Containers
# -----------------------------------------------------------------------------

init: ## First setup: .env, ports, images, dependencies, demo database
	@if [ ! -f .env ]; then \
		sed -e "s/^USER_ID=.*/USER_ID=$$(id -u)/" -e "s/^GROUP_ID=.*/GROUP_ID=$$(id -g)/" .env.example > .env; \
		echo ".env created from .env.example"; \
	fi
	$(MAKE) ports
	$(DC) up -d --build --wait
	$(MAKE) install
	$(MAKE) demo-install
	$(MAKE) up

ports: ## Derive a unique host port for PostgreSQL from COMPOSE_PROJECT_NAME
	@PROJECT="$$(grep -E '^COMPOSE_PROJECT_NAME=' .env | tail -n1 | cut -d= -f2 | tr -d '\r')"; \
	SLOT=$$(printf '%s' "$$PROJECT" | cksum | awk '{print $$1 % 200}'); \
	sed -i.bak -e "s/^DB_HOST_PORT=.*/DB_HOST_PORT=$$((15000 + SLOT))/" .env && rm -f .env.bak; \
	echo "DB_HOST_PORT=$$((15000 + SLOT))"

up: ## Start the containers
	$(DC) up -d
	@echo "Demo:    https://$(COMPOSE_PROJECT_NAME).dev.localhost"
	@echo "Adminer: https://$(COMPOSE_PROJECT_NAME)-adminer.dev.localhost"
	@echo "Mailpit: https://$(COMPOSE_PROJECT_NAME)-mailpit.dev.localhost"

down: ## Stop the containers
	$(DC) down

restart: ## Restart the containers
	$(DC) restart

rebuild: ## Rebuild the images and restart
	$(DC) build --pull
	$(DC) up -d --force-recreate

destroy: ## Stop the containers and delete their volumes (database included)
	$(DC) down -v --remove-orphans

logs: ## Follow the logs (usage: make logs s=nginx)
	$(DC) logs -f $(or $(s),app)

shell: ## Shell in the app container
	$(DC) exec --user www-data app bash

# -----------------------------------------------------------------------------
# Dependencies
# -----------------------------------------------------------------------------

install: ## Install the bundle dependencies
	$(COMPOSER) install

update: ## Update the bundle dependencies
	$(COMPOSER) update

composer: ## Composer at the bundle root (usage: make composer c='require foo/bar')
	$(COMPOSER) $(c)

# -----------------------------------------------------------------------------
# Demo app (demo/, served on https://<project>.dev.localhost)
# -----------------------------------------------------------------------------

demo-install: ## Install the demo app and create its schema
	$(EXEC_DEMO) composer install
	$(DEMO) doctrine:migrations:migrate --no-interaction --allow-no-migration

demo-update: ## Refresh the demo after a change of the bundle dependencies
	$(EXEC_DEMO) composer update crudkit/crudkit-bundle --with-dependencies

demo-test: ## Run the tests of the demo app (generated resource tests included)
	$(EXEC_DEMO) php vendor/bin/phpunit $(f)

demo-fixtures: ## Add sample data to the demo (appends: existing accounts are kept)
	$(DEMO) doctrine:fixtures:load --append --no-interaction

demo-reset: ## Recreate the demo database
	$(DEMO) doctrine:database:drop --force --if-exists
	$(DEMO) doctrine:database:create
	$(DEMO) doctrine:migrations:migrate --no-interaction --allow-no-migration

console: ## bin/console of the demo app (usage: make console c='debug:router')
	$(DEMO) $(c)

# -----------------------------------------------------------------------------
# Tests and quality (the CI runs `make qa`)
# -----------------------------------------------------------------------------

test: ## All the tests (usage: make test f='--filter=MyTest')
	$(BIN)/phpunit $(f)

test-unit: ## Unit tests only
	$(BIN)/phpunit --testsuite=unit $(f)

test-functional: ## Functional tests only (tests kernel + PostgreSQL)
	$(BIN)/phpunit --testsuite=functional $(f)

coverage: ## Tests with HTML coverage in var/coverage
	$(EXEC) php -d pcov.enabled=1 vendor/bin/phpunit --coverage-html=var/coverage --coverage-text

phpstan: ## PHPStan level 10
	$(BIN)/phpstan analyse --memory-limit=1G

rector: ## Rector, dry run
	$(BIN)/rector --dry-run

rector-fix: ## Rector, apply
	$(BIN)/rector

cs: ## PHP-CS-Fixer, dry run
	$(BIN)/php-cs-fixer fix --dry-run --diff

cs-fix: ## PHP-CS-Fixer, apply
	$(BIN)/php-cs-fixer fix

phpcs: ## PHP_CodeSniffer (PSR-12 safety net)
	$(BIN)/phpcs

lint: ## Composer validation, YAML, Twig and the tests container
	$(COMPOSER) validate --strict
	$(EXEC) php tests/console lint:yaml config translations --parse-tags
	$(EXEC) php tests/console lint:twig templates
	$(EXEC) php tests/console lint:container

audit: ## Known vulnerabilities in the dependencies
	$(COMPOSER) audit

qa: lint cs phpcs rector phpstan test audit ## Every check, as the CI does

fix: rector-fix cs-fix ## Rector then PHP-CS-Fixer

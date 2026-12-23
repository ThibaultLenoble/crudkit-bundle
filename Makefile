# Everything runs inside the app container: never PHP or Composer on the host.
# Commands run at the repository root (the bundle).

DC = docker compose --project-directory . --env-file .env -f docker/compose/dev/docker-compose.yml
ifneq ("$(wildcard docker/compose/dev/docker-compose-override.yml)","")
	DC += -f docker/compose/dev/docker-compose-override.yml
endif

# In the CI (GitLab sets CI=true) the job container already is the PHP environment
ifeq ($(CI),true)
	EXEC      =
else
	EXEC      = $(DC) exec --user www-data app
endif
COMPOSER  = $(EXEC) composer
BIN       = $(EXEC) php vendor/bin

COMPOSE_PROJECT_NAME := $(shell sh -c "grep -E '^COMPOSE_PROJECT_NAME=' .env 2>/dev/null | tail -n1 | cut -d '=' -f2 | tr -d '\r'")

.DEFAULT_GOAL := help
.PHONY: help init ports up down restart rebuild destroy logs shell install update composer \
	test test-unit test-functional coverage phpstan rector rector-fix cs cs-fix \
	phpcs lint audit qa fix

help: ## Show this help
	@grep -hE '^[a-zA-Z_-]+:.*?## .*$$' $(MAKEFILE_LIST) | awk 'BEGIN {FS = ":.*?## "}; {printf "  \033[36m%-16s\033[0m %s\n", $$1, $$2}'

# -----------------------------------------------------------------------------
# Containers
# -----------------------------------------------------------------------------

init: ## First setup: .env, ports, images, dependencies
	@if [ ! -f .env ]; then \
		sed -e "s/^USER_ID=.*/USER_ID=$$(id -u)/" -e "s/^GROUP_ID=.*/GROUP_ID=$$(id -g)/" .env.example > .env; \
		echo ".env created from .env.example"; \
	fi
	$(MAKE) ports
	$(DC) up -d --build --wait
	$(MAKE) install
	$(MAKE) up

ports: ## Derive a unique host port for PostgreSQL from COMPOSE_PROJECT_NAME
	@PROJECT="$$(grep -E '^COMPOSE_PROJECT_NAME=' .env | tail -n1 | cut -d= -f2 | tr -d '\r')"; \
	SLOT=$$(printf '%s' "$$PROJECT" | cksum | awk '{print $$1 % 200}'); \
	sed -i.bak -e "s/^DB_HOST_PORT=.*/DB_HOST_PORT=$$((15000 + SLOT))/" .env && rm -f .env.bak; \
	echo "DB_HOST_PORT=$$((15000 + SLOT))"

up: ## Start the containers
	$(DC) up -d
	@echo "Adminer: https://$(COMPOSE_PROJECT_NAME)-adminer.dev.localhost"

down: ## Stop the containers
	$(DC) down

restart: ## Restart the containers
	$(DC) restart

rebuild: ## Rebuild the images and restart
	$(DC) build --pull
	$(DC) up -d --force-recreate

destroy: ## Stop the containers and delete their volumes (database included)
	$(DC) down -v --remove-orphans

logs: ## Follow the logs (usage: make logs s=db)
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
# Tests and quality (the CI runs `make qa`)
# -----------------------------------------------------------------------------

test: ## All the tests (usage: make test f='--filter=MyTest')
	$(BIN)/phpunit $(f)

test-unit: ## Unit tests only
	$(BIN)/phpunit --testsuite=unit $(f)

test-functional: ## Functional tests only (tests kernel + PostgreSQL)
	$(BIN)/phpunit --testsuite=functional $(f)

coverage: ## Tests with HTML coverage in var/coverage
	@# A fresh container, so that the code run at compile time (bundle, extension, passes) is measured
	$(EXEC) rm -rf var/tests/cache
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

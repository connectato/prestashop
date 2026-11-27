# Every command runs in Docker (docker/compose.yml): ps8 is PrestaShop 8.0 on
# PHP 7.2, ps9 is PrestaShop 9.2 on PHP 8.5. Nothing needs PHP on the host.
# CI runs one shop of its own: make test COMPOSE_FILE=docker/compose.ci.yml SHOPS=shop
SHOPS ?= ps8 ps9
COMPOSE_FILE ?= docker/compose.yml
# Another copy of the shops beside this one (a second worktree):
#   make up PROJECT=connectato-prestashop-carriers PS8_PORT=8181 PS9_PORT=8191
PROJECT ?= connectato-prestashop
PS8_PORT ?= 8081
PS9_PORT ?= 8091
export COMPOSE_PROJECT_NAME = $(PROJECT)
export PS8_PORT
export PS9_PORT
COMPOSE := docker compose -f $(COMPOSE_FILE)
MODULE := /var/www/html/modules/connectato
TOOLS := docker run --rm -v "$(CURDIR)":/app -w /app -u $$(id -u):$$(id -g) composer:2
SHIPPED := connectato.php controllers src

.PHONY: up down romanian tunnel tunnel-stop vendor test-deps deps test lint phpstan cs cs-fix check release-zip

up: vendor
	$(COMPOSE) up -d --wait --wait-timeout 900

down:
	$(COMPOSE) down

## A shop made Romanian, as Connectato's options expect (RON, Romanian): make romanian SHOP=ps9
romanian:
	$(COMPOSE) exec -T -u www-data -w /var/www/html $(SHOP) php $(MODULE)/docker/scripts/romanian-shop.php

## A shop opened to a Connectato on this machine: make tunnel SHOP=ps9 (docker/tunnel.sh).
tunnel: vendor
	docker/tunnel.sh start $(SHOP)

tunnel-stop:
	docker/tunnel.sh stop

## The module's autoloader and the tools: before the shops start, since a
## shop's install loads every module on disk.
vendor:
	$(TOOLS) composer install --no-interaction
	$(TOOLS) composer install --no-interaction -d tools

## PHPUnit resolved for each running shop's own PHP.
test-deps:
	@test -f tools/composer.phar || docker run --rm --entrypoint cat composer:2 /usr/bin/composer > tools/composer.phar
	@for shop in $(SHOPS); do \
		$(COMPOSE) exec -T -w $(MODULE)/tests -e COMPOSER_VENDOR_DIR=vendor-$$shop $$shop php ../tools/composer.phar update --no-interaction --quiet || exit 1; \
	done

deps: vendor test-deps

## Unit and integration tests in both shops. The module is installed first, in
## a process of its own: PrestaShop caches a request's hook list, so a module
## installed inside the test run would not reach its own hooks.
test:
	@for shop in $(SHOPS); do \
		echo "== $$shop"; \
		$(COMPOSE) exec -T -u www-data -w /var/www/html $$shop php bin/console prestashop:module install connectato > /dev/null || exit 1; \
		$(COMPOSE) exec -T -u www-data -w $(MODULE) $$shop php tests/vendor-$$shop/bin/phpunit -c tests/phpunit.xml || exit 1; \
	done

## Every shipped file parses on the oldest PHP (ps8) and the newest (ps9).
lint:
	@for shop in $(SHOPS); do \
		echo "== $$shop"; \
		$(COMPOSE) exec -T -w $(MODULE) $$shop sh -c 'for f in $$(find $(SHIPPED) -name "*.php"); do php -l "$$f" > /dev/null || exit 1; done' || exit 1; \
	done

## PHPStan at max against each shop's own PrestaShop sources, as the shops'
## www-data (uid 33): as root it would leave cache files Apache cannot write.
phpstan:
	@for shop in $(SHOPS); do \
		echo "== $$shop"; \
		docker run --rm --volumes-from $$($(COMPOSE) ps -q $$shop) -u 33:33 -e HOME=/tmp -e _PS_ROOT_DIR_=/var/www/html -w $(MODULE) --entrypoint php composer:2 \
			tools/vendor/bin/phpstan analyse --no-progress --memory-limit=1G || exit 1; \
	done

cs:
	$(TOOLS) php tools/vendor/bin/php-cs-fixer fix --dry-run --diff

cs-fix:
	$(TOOLS) php tools/vendor/bin/php-cs-fixer fix

check: lint cs phpstan test

## The release zips, built as the release workflow builds them on a tag
## (tools/release/build.php): build/connectato.zip (the GitHub build, with
## the updater) and build/connectato-addons.zip (the Addons build, without).
## RELEASE_SIGNING_KEY_FILE=<file> also signs the GitHub build, beside it.
## Git runs in the container: a worktree's repository is mounted at its path.
GIT_COMMON_DIR := $(shell git rev-parse --path-format=absolute --git-common-dir 2>/dev/null)
RELEASE := docker run --rm -v "$(CURDIR)":/app -v "$(GIT_COMMON_DIR)":"$(GIT_COMMON_DIR)":ro -w /app -u $$(id -u):$$(id -g) \
	-e COMPOSER_HOME=/tmp/composer -e GIT_CONFIG_COUNT=1 -e GIT_CONFIG_KEY_0=safe.directory -e GIT_CONFIG_VALUE_0='*'

release-zip: vendor
	$(RELEASE) composer:2 php tools/release/build.php build
	@if [ -n "$(RELEASE_SIGNING_KEY_FILE)" ]; then \
		$(RELEASE) -v "$(abspath $(RELEASE_SIGNING_KEY_FILE))":/run/release-signing-key:ro -e RELEASE_SIGNING_KEY_FILE=/run/release-signing-key composer:2 php tools/release/sign.php build/connectato.zip; \
	fi

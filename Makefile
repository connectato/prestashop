# Every command runs in Docker (docker/compose.yml): ps8 is PrestaShop 8.0 on
# PHP 7.2, ps9 is PrestaShop 9.2 on PHP 8.5. Nothing needs PHP on the host.
# CI runs one shop of its own: make test COMPOSE_FILE=docker/compose.ci.yml SHOPS=shop
SHOPS ?= ps8 ps9
COMPOSE_FILE ?= docker/compose.yml
COMPOSE := docker compose -f $(COMPOSE_FILE)
MODULE := /var/www/html/modules/connectato
TOOLS := docker run --rm -v "$(CURDIR)":/app -w /app -u $$(id -u):$$(id -g) composer:2
SHIPPED := connectato.php src

.PHONY: up down vendor test-deps deps test lint phpstan cs cs-fix check

up: vendor
	$(COMPOSE) up -d --wait --wait-timeout 900

down:
	$(COMPOSE) down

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

## Unit and integration tests in both shops.
test:
	@for shop in $(SHOPS); do \
		echo "== $$shop"; \
		$(COMPOSE) exec -T -w $(MODULE) $$shop php tests/vendor-$$shop/bin/phpunit -c tests/phpunit.xml || exit 1; \
	done

## Every shipped file parses on the oldest PHP (ps8) and the newest (ps9).
lint:
	@for shop in $(SHOPS); do \
		echo "== $$shop"; \
		$(COMPOSE) exec -T -w $(MODULE) $$shop sh -c 'for f in $$(find $(SHIPPED) -name "*.php"); do php -l "$$f" > /dev/null || exit 1; done' || exit 1; \
	done

## PHPStan at max against each shop's own PrestaShop sources.
phpstan:
	@for shop in $(SHOPS); do \
		echo "== $$shop"; \
		docker run --rm --volumes-from $$($(COMPOSE) ps -q $$shop) -e _PS_ROOT_DIR_=/var/www/html -w $(MODULE) --entrypoint php composer:2 \
			tools/vendor/bin/phpstan analyse --no-progress --memory-limit=1G || exit 1; \
	done

cs:
	$(TOOLS) php tools/vendor/bin/php-cs-fixer fix --dry-run --diff

cs-fix:
	$(TOOLS) php tools/vendor/bin/php-cs-fixer fix

check: lint cs phpstan test

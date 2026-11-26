# DISCLAIMER: This file has been written with AI support
# Config comes from config.example.ini (committed defaults), overridden by
# config.ini (gitignored, created automatically on first run).
include config.example.ini
-include config.ini

PORT ?= 8080
PHP_BIN ?= php
URL = http://localhost:$(PORT)

COMPOSE = docker compose --env-file config.ini

# The MariaDB client runs INSIDE the db container, so nothing has to be
# installed on the host. In there the server is always localhost:3306,
# which is why no -h/-P flags are needed. MYSQL_PWD keeps the password off
# the command line and avoids the client prompting on an empty password.
DB_RUN = $(COMPOSE) exec -T -e MYSQL_PWD=$(DB_PASS) db mariadb -u$(DB_USER) $(DB_NAME)

.PHONY: help
help:
	@echo ""
	@echo "  make db          first-time setup: start, load schema, load seed data"
	@echo "  make dev         serve the site at $(URL) (starts the database first)"
	@echo ""
	@echo "  make db-up       start the database and phpMyAdmin"
	@echo "  make db-down     stop them (data is kept)"
	@echo "  make db-schema   load schema.sql"
	@echo "  make db-seed     load seed.sql"
	@echo "  make db-reset    wipe the database and rebuild from schema.sql + seed.sql"
	@echo "  make db-shell    open a SQL prompt"
	@echo ""

# Created on first run so both make and Compose always have a complete file.
config.ini:
	@cp config.example.ini $@
	@echo "created $@ from config.example.ini"

.PHONY: db
db: db-reset
	@echo ""
	@echo "database ready. phpMyAdmin: http://localhost:$(PMA_PORT)  (user $(DB_USER))"
	@echo "next: make dev"
	@echo ""

.PHONY: db-up
db-up: config.ini
	@$(COMPOSE) up -d
	@printf "waiting for mariadb"
	@until $(COMPOSE) exec -T db healthcheck.sh --connect --innodb_initialized >/dev/null 2>&1; do printf "."; sleep 1; done
	@echo " ready"

.PHONY: db-down
db-down: config.ini
	@$(COMPOSE) down

.PHONY: db-schema
db-schema: db-up
	@$(DB_RUN) < db/schema.sql
	@echo "schema.sql loaded into $(DB_NAME)"

.PHONY: db-seed
db-seed: db-up
	@$(DB_RUN) < db/seed.sql
	@echo "seed.sql loaded into $(DB_NAME)"

# Destroys the volume, so schema.sql is re-read from scratch. This is the
# one to use whenever you change schema.sql.
.PHONY: db-reset
db-reset: config.ini
	@$(COMPOSE) down -v
	@$(MAKE) --no-print-directory db-up db-schema db-seed

.PHONY: db-shell
db-shell: db-up
	@$(COMPOSE) exec -e MYSQL_PWD=$(DB_PASS) db mariadb -u$(DB_USER) $(DB_NAME)

COMPOSER_CMD ?= composer

.PHONY: deps
deps:
	@$(COMPOSER_CMD) install --no-interaction

.PHONY: dev
dev: db-up deps
	@echo ""
	@echo "bid4it ready at $(URL)"
	@echo "phpMyAdmin at http://localhost:$(PMA_PORT)"
	@echo "press ctrl-c to stop"
	@echo ""
	@sleep 0.5 && open $(URL)
	@$(PHP_BIN) -S localhost:$(PORT)

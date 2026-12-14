# Comenzi uzuale pentru dezvoltare cu Docker.
COMPOSE ?= docker compose

.PHONY: help up down build logs shell test fresh ps

help: ## Afișează comenzile disponibile
	@grep -E '^[a-zA-Z_-]+:.*?## ' $(MAKEFILE_LIST) | awk 'BEGIN {FS = ":.*?## "}; {printf "  %-8s %s\n", $$1, $$2}'

up: ## Construiește imaginile și pornește aplicația (http://localhost:8004)
	$(COMPOSE) up -d --build

down: ## Oprește containerele (datele rămân în volume)
	$(COMPOSE) down

build: ## Reconstruiește imaginile
	$(COMPOSE) build

logs: ## Urmărește logurile
	$(COMPOSE) logs -f

ps: ## Starea containerelor
	$(COMPOSE) ps

shell: ## Shell în containerul aplicației
	$(COMPOSE) exec -u www-data app sh

test: ## Rulează Pint, Larastan și Pest într-un container
	$(COMPOSE) --profile tools run --rm --build test

fresh: ## Reface baza de date de la zero (migrate:fresh --seed)
	$(COMPOSE) exec -u www-data app php artisan migrate:fresh --seed --force

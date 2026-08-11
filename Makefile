.DEFAULT_GOAL := help
.PHONY: help install audit back front test lint fixtures up down clean

BACKEND  := backend
FRONTEND := frontend

help: ## Show the available targets
	@grep -hE '^[a-z-]+:.*?## ' $(MAKEFILE_LIST) \
		| awk 'BEGIN {FS = ":.*?## "}; {printf "  \033[36m%-10s\033[0m %s\n", $$1, $$2}'

install: ## Install both dependency trees
	cd $(BACKEND) && composer install
	cd $(FRONTEND) && npm ci

MONTH ?= 2026-07

audit: ## Check the source files before trusting any figure (start here). MONTH=YYYY-MM
	cd $(BACKEND) && php bin/console payroll:audit --month=$(MONTH)

back: ## Serve the API on :8000
	cd $(BACKEND) && symfony server:start --port=8000

front: ## Serve the screen on :3000
	cd $(FRONTEND) && npm run dev

test: ## Run every test in both stacks
	cd $(BACKEND) && composer test
	cd $(FRONTEND) && npm run test

lint: ## Run every static check in both stacks
	cd $(BACKEND) && composer lint
	cd $(FRONTEND) && npm run format:check && npm run typecheck && npm run lint && npm run knip

fixtures: ## Regenerate the synthetic dataset and its expected result
	cd $(BACKEND) && php bin/console payroll:generate-fixtures

up: ## Run both services in containers
	docker compose up --build

down: ## Stop the containers
	docker compose down

clean: ## Remove build output and caches
	rm -rf $(BACKEND)/var/cache $(BACKEND)/var/log $(FRONTEND)/.next

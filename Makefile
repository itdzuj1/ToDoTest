.PHONY: up down build logs backend-shell frontend-shell migrate seed fresh lint test-db test check

up:
	docker compose up -d --build

down:
	docker compose down

build:
	docker compose build

logs:
	docker compose logs -f

backend-shell:
	docker compose exec backend sh

frontend-shell:
	docker compose exec frontend sh

migrate:
	docker compose exec backend php artisan migrate

seed:
	docker compose exec backend php artisan db:seed

fresh:
	docker compose exec backend php artisan migrate:fresh --seed

lint:
	docker compose exec -T frontend npm run lint
	docker compose exec -T frontend npm run format:check
	docker compose exec -T backend composer format:test
	docker compose exec -T backend composer analyse

test-db:
	printf '%s\n' "SELECT 'CREATE DATABASE todo_phpunit' WHERE NOT EXISTS (SELECT FROM pg_database WHERE datname = 'todo_phpunit')\gexec" \
		| docker compose exec -T postgres psql -U todo -d postgres -v ON_ERROR_STOP=1 -q

test: test-db
	docker compose exec -T frontend npm run test:run
	docker compose exec -T backend composer test

check: lint test
	docker compose exec -T frontend npm run typecheck
	docker compose exec -T frontend npm run build


DOCKER_EXEC = docker compose exec php

.DEFAULT_GOAL := help

help:
	@echo "=============================================="
	@echo "  Available commands for Laravel + Docker"
	@echo "=============================================="
	@echo ""
	@echo "  [CACHE]"
	@echo "  make cache-clear     - Clear all Laravel caches (config, view, route, cache)"
	@echo ""
	@echo "  [QUEUES]"
	@echo "  make queue-run       - Start the queue worker in the current terminal"
	@echo "  make queue-flush     - Clear the failed_jobs table"
	@echo "  make queue-reset     - Flush failed_jobs and restart queue workers"
	@echo ""
	@echo "  [DATABASE]"
	@echo "  make migrate         - Drop all tables, re-run migrations and seeders"
	@echo ""
	@echo "  [OTHER]"
	@echo "  make logs            - Tail PHP container logs in real-time"
	@echo "  make install         - Install composer dependencies"
	@echo "  make tinker          - Open Laravel Tinker (REPL)"
	@echo "  make test            - Run PHPUnit tests"
	@echo "  make analyse         - Run Larastan (PHPStan) static analysis"
	@echo ""

cache-clear:
	@echo "[INFO] Clearing all Laravel caches..."
	$(DOCKER_EXEC) php artisan optimize:clear
	@echo "[OK] Caches cleared successfully!"

queue-flush:
	@echo "[INFO] Flushing failed_jobs table..."
	$(DOCKER_EXEC) php artisan queue:flush
	@echo "[OK] Failed jobs cleared!"

queue-reset: queue-flush
	@echo "[INFO] Restarting queue workers..."
	$(DOCKER_EXEC) php artisan queue:restart
	@echo "[OK] Restart signal sent. Run 'make queue-run' in a separate terminal!"

queue-run:
	@echo "[INFO] Starting queue worker (Press Ctrl+C to stop)..."
	$(DOCKER_EXEC) php artisan queue:work --tries=3 --sleep=3

migrate:
	@echo "[WARNING] This will drop all data in the database!"
	@read -p "Are you sure? (y/N): " confirm && [ "$$confirm" = "y" ] || (echo "Cancelled."; exit 1)
	$(DOCKER_EXEC) php artisan migrate:fresh --seed
	@echo "[OK] Database refreshed!"

logs:
	docker compose logs -f php

install:
	$(DOCKER_EXEC) composer install
	@echo "[OK] Dependencies installed!"

tinker:
	$(DOCKER_EXEC) php artisan tinker

test:
	$(DOCKER_EXEC) php artisan test

analyse:
	$(DOCKER_EXEC) composer analyse

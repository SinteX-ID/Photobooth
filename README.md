# Photobooth Web App (UMKM)

Browser-based photobooth kiosk built with Laravel 13 (PHP 8.5) and Docker.

## Prerequisites

- Docker Desktop / Docker Engine with Compose v2

No PHP, Composer, or Node.js needs to be installed on the host.

## Stack

- Laravel 13 (`^13.0`) on PHP 8.5 (FPM)
- MySQL 9.7.0
- Caddy 2 (web server)
- Vite (built in a Node container)
- Queue: database driver (`worker` container)
- Scheduler: `schedule:work` container

## Local setup (Docker only)

```bash
# 1) Build and start services
docker compose --profile dev up -d --build

# 2) Install PHP dependencies (first run / when vendor volume is missing)
docker compose exec app composer install

# 3) Create app key (first run)
docker compose exec app php artisan key:generate

# 4) Run migrations
docker compose exec app php artisan migrate

# 5) Install frontend deps and start Vite dev server
docker compose run --rm node npm install
docker compose run --rm --service-ports --profile dev node npm run dev -- --host 0.0.0.0 --port 5173
```

Alternative: use the Makefile shortcuts (`make up`, `make test`, etc.).

## URLs

- Booth: http://localhost:8000
- phpMyAdmin (dev): http://localhost:8080 (login: `photobooth` / `secret`)
- Vite dev server: http://localhost:5173

## Useful commands

```bash
# Start / stop
docker compose --profile dev up -d --build
docker compose down --remove-orphans

# App shell
docker compose exec app sh

# Artisan / tests / Pint
docker compose exec app php artisan test
docker compose exec app ./vendor/bin/pint

# Logs
docker compose logs -f --tail=200

# Fresh DB (LOCAL ONLY - destructive)
docker compose exec app php artisan migrate:fresh --seed
```

## Production

```bash
docker compose -f docker-compose.yml -f docker-compose.prod.yml up -d --build
```

Production compose expects a server-side `.env` (not committed) with real secrets and `SERVER_NAME` set. Production runs with no bind mounts, no published DB/phpMyAdmin ports, read-only root filesystem, dropped capabilities, and resource limits.

## Notes

- Do not install PHP/Composer/Node on the host; use Docker commands only.
- `.env` is local-only and must never be committed.
- Schema changes are migration-only.
- phpMyAdmin is for inspection only (dev profile).

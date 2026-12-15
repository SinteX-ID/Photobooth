.PHONY: up down logs shell test test-mariadb fresh pint npm-install vite-build cron-scheduler cron-worker

up:
	docker compose --profile dev up -d --build

down:
	docker compose down --remove-orphans

logs:
	docker compose logs -f --tail=200

shell:
	docker compose exec app sh

test:
	docker compose exec app php artisan test

test-mariadb:
	docker compose exec app ./vendor/bin/phpunit -c phpunit.mariadb.xml

fresh:
	docker compose exec app php artisan migrate:fresh --seed

pint:
	docker compose exec app ./vendor/bin/pint

npm-install:
	docker compose run --rm node npm install

vite-build:
	docker compose run --rm node npm run build

# The two cPanel cron lines, with the host's disable_functions mirrored.
cron-scheduler:
	docker compose --profile cron run --rm scheduler

cron-worker:
	docker compose --profile cron run --rm worker

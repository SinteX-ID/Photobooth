.PHONY: up down logs shell test fresh build pint npm-install vite-build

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

fresh:
	docker compose exec app php artisan migrate:fresh --seed

build:
	docker compose -f docker-compose.yml -f docker-compose.prod.yml build

pint:
	docker compose exec app ./vendor/bin/pint

npm-install:
	docker compose run --rm node npm install

vite-build:
	docker compose run --rm node npm run build

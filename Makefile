
SAIL := ./vendor/bin/sail

.PHONY: install up down dev build test migrate freshseed routes tinker

install: # Series of commands which install what is necessary for the application
	docker run --rm -v "$(CURDIR)":/opt -w /opt laravelsail/php84-composer:latest composer install
	cp -n .env.example .env
	$(SAIL) up -d --wait
	$(SAIL) artisan key:generate
	$(SAIL) artisan migrate --seed
	$(SAIL) npm install
	$(SAIL) npm run build

up:
	$(SAIL) up -d --wait

down:
	$(SAIL) down

dev:
	$(SAIL) npm run dev

build:
	$(SAIL) npm run build

test:
	$(SAIL) artisan test

migrate:
	$(SAIL) artisan migrate

freshseed: # Empties and repopulates tables
	$(SAIL) artisan migrate:fresh --seed

routes: # Show all routes within the application
	$(SAIL) artisan route:list

tinker:
	$(SAIL) artisan tinker

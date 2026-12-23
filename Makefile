.PHONY: dev build up down test lint migrate seed logs

dev:
	docker compose -f docker-compose.dev.yml up

build:
	docker compose build

up:
	docker compose up -d

down:
	docker compose down

test:
	cd api && npm test
	cd client && npm test

lint:
	cd api && npm run lint
	cd client && npm run lint

migrate:
	cd api && npx prisma migrate dev

seed:
	cd api && npx prisma db seed

logs:
	docker compose logs -f

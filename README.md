# Comic Universe Search Engine

A search engine for comic book characters, issues, volumes and story arcs,
powered by the Comic Vine API — plus Marvel character/comic/series search,
superhero enrichment and per-user release tracking with notifications.

## Built with

- PHP 8.4 / Laravel 11 (Sanctum SPA auth, JSON API)
- React 19 / Vite 8 (single-page app, same origin as the API)
- PostgreSQL 16
- Docker Compose

## Features

- Search for characters, issues, volumes and story arcs (Comic Vine)
- Search characters, comics and series (Marvel)
- View detailed info, descriptions, creators, powers and first appearances
- Superhero/Google Books enrichment for characters
- Sign in to track releases and get notified about new issues
- Paginated results

## Getting started (Docker)

The whole stack (Postgres, Laravel API, nginx serving the built SPA) runs with
Docker Compose.

### 1. Configure the environment

```bash
cp .env.example .env
```

Edit `.env` and set at least:

```
COMIC_VINE_API_KEY=your_key_here   # required: Comic Vine search and details
```

Optional:

```
MARVEL_PUBLIC_KEY=        # Marvel search is disabled (503) without both keys
MARVEL_PRIVATE_KEY=
GOOGLE_BOOKS_API_KEY=     # raises the Google Books rate limit for /api/enrich/*
DB_PASSWORD=secret        # matches the compose postgres defaults
SANCTUM_STATEFUL_DOMAINS=localhost:8080,localhost:3000
FRONTEND_URL=http://localhost:8080
```

Get a Comic Vine key at [comicvine.gamespot.com/api](https://comicvine.gamespot.com/api/)
and Marvel keys at [developer.marvel.com](https://developer.marvel.com/).

### 2. Build and start

```bash
docker compose up -d --build
docker compose exec app php artisan key:generate
docker compose exec app php artisan migrate --force
```

### 3. Open the app

- App: http://localhost:8080
- Health check: http://localhost:8080/up

Shutdown:

```bash
docker compose down          # add -v to also drop the database volume
```

## Local development (without Docker)

Requirements: PHP 8.4 with `pdo_pgsql`, Composer, Node 22.

```bash
composer install
cp .env.example .env         # point DB_* at a reachable Postgres
php artisan key:generate
php artisan migrate
npm --prefix client install
php artisan serve            # API on http://localhost:8000
npm --prefix client run dev  # SPA with /api proxy on http://localhost:3000
```

The compose file also has a `dev`-profile client service (Vite on :3000) if you
prefer containers: `docker compose --profile dev up client`.

## Tests

```bash
php artisan test                  # Laravel suite (SQLite in-memory, no network)
npm --prefix client run test      # Vitest client suite
npm --prefix client run build     # production SPA build
```

## Release tracking

New-issue detection is a scheduled artisan command:

```bash
php artisan releases:check        # run it now
php artisan schedule:list         # the scheduler service runs it daily at 08:00
```

Tracked users receive in-app notifications; the SPA polls the bell from
`/api/releases/notifications`.

## Attribution

Data provided by [Comic Vine](https://comicvine.gamespot.com/). Used for non-commercial purposes only.
Marvel character and comic data provided by Marvel. © 2025 MARVEL.

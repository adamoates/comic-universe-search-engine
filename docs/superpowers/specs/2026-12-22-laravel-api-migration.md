# Comic Universe Search Engine — Migration Plan: Laravel API + React SPA

Updated 2026-12-22. Replaces the earlier Inertia plan. Tickets: `docs/superpowers/plans/2026-12-22-laravel-api-hermes-tickets.md`.

PHP 8.4 everywhere (host, Hermes worker, CI, Docker).

## Context

The running MVP is a Node.js/Express API (`api/`) plus a React 19 SPA (`client/`, Vite) talking to it over
`/api/*`. It stores data in a JSON file (`api/data/store.json`), has no auth and no tests, and every user
shares one tracked list.

Goal: replace Express with a **Laravel 11 JSON API** and keep the **existing React SPA** as the frontend.
Laravel never renders pages; React stays a standalone Vite app.

- PostgreSQL via Eloquent replaces the JSON store (SQLite for local dev and tests)
- Sanctum SPA (cookie) auth: tracked items and notifications become per-user
- Daily scheduled release check (`releases:check`) alongside the manual "Check Now"
- Laravel Cache (database store) for third-party API responses; Redis optional, not required
- Pest test suite
- Form Requests, typed exceptions and one JSON error shape

## Ground rules

- **The API contract does not change.** Same URLs, methods, status codes and JSON shapes as Express (table
  below), so `client/` keeps working while the backend is swapped underneath it.
- **Error shape stays `{ "error": "message" }`.** The client reads `data.error` everywhere. Validation
  errors return 422 with `{ "error": "<first message>", "errors": { field: [...] } }`.
- **Stop adding features to Express.** Anything new goes into Laravel.
- **One origin.** In dev, Vite proxies `/api`, `/sanctum`, `/login`, `/logout`, `/register`,
  `/forgot-password` and `/reset-password` to Laravel. In Docker, nginx does the same and serves the SPA build
  for everything else. One origin means no CORS and simple cookies.

## Current state (2026-12-22)

| Area | State |
|---|---|
| Laravel 11.50 scaffold, Breeze (Inertia/React stack), Sanctum, Pest 4 | Installed |
| Migrations: `tracked_items`, `comic_notifications` | Written, not yet run against Postgres |
| Models `TrackedItem`, `ComicNotification` + factories | Written |
| Inertia leftovers: `resources/js/`, `HandleInertiaRequests`, `inertiajs/inertia-laravel`, `tightenco/ziggy`, root `package.json` React 18 deps, `routes/web.php` Inertia pages | **To remove** |
| `client/` | React 19.3, Vite 8; CSRF header, error handling, abort, a11y, lazy-load fixes merged; reads snake_case fields through the temporary `toSnakeFields` shim in `App.jsx` |
| Express `api/` | Still what runs in OrbStack (`app` :4000, `client` :3001) |

## Architecture

```
browser ──► nginx :8080 ─┬─ /api/*, /sanctum/*, auth routes ──► php-fpm (Laravel API)
                         └─ everything else ─────────────────► client/dist (React SPA build)

dev:  browser ──► Vite :3000 (client/) ── proxy ──► php artisan serve :8000
```

### Auth flow (Sanctum SPA mode)

1. SPA calls `GET /sanctum/csrf-cookie`; Laravel sets the `XSRF-TOKEN` cookie.
2. SPA sends `POST /login` (or `/register`) as JSON with `X-XSRF-TOKEN: <decoded cookie value>`.
3. Laravel starts a session cookie; later `/api/*` calls carry it automatically (same origin).
4. `GET /api/user` returns the signed-in user, or 401 when signed out.

Laravel side: `$middleware->statefulApi()` in `bootstrap/app.php`; `SANCTUM_STATEFUL_DOMAINS` lists the SPA
host(s) (`localhost:3000`, `localhost:8080`); Breeze **API stack** auth controllers return JSON or 204, not
redirects.

Client side: one `client/src/lib/api.js` helper wraps `fetch` with `credentials: "same-origin"`, the
`X-XSRF-TOKEN` header on POST/PUT/DELETE, JSON parsing and `{error}` handling. It **replaces the current
`X-CSRF-TOKEN` meta-tag header**: there is no Blade page, so no meta tag.

## API contract (must match Express)

| Method | Path | Auth | Success response |
|---|---|---|---|
| GET | `/api/search?query&type&page` | public | `{results, total, page, limit}` |
| GET | `/api/characters/{id}` | public | Comic Vine character object |
| GET | `/api/issues/{id}` | public | Comic Vine issue object |
| GET | `/api/marvel/search?query&type&page` | public | Marvel search result (503 if keys unset) |
| GET | `/api/marvel/characters/{id}` | public | Marvel character (404 if missing) |
| GET | `/api/marvel/comics/{id}` | public | Marvel comic (404 if missing) |
| GET | `/api/enrich/character/{name}` | public | SuperHero data (404 if missing) |
| GET | `/api/enrich/isbn/{isbn}` | public | Google Books volume (404, 429 on rate limit) |
| GET | `/api/enrich/book?title` | public | `{results}` |
| GET | `/api/user` | auth | current user |
| GET | `/api/session` | public | `{user}` (null when signed out); the SPA's startup check, so opening the app logs no 401 |
| GET | `/api/releases/tracked` | auth | `{tracked: [...]}` |
| POST | `/api/releases/track` | auth | 201 + the tracked item |
| DELETE | `/api/releases/track/{id}` | auth | `{success: true}` (404 if not the user's) |
| GET | `/api/releases/upcoming` | auth | `{releases: [...]}` |
| POST | `/api/releases/check` | auth | check summary + new notifications |
| GET | `/api/releases/notifications` | auth | `{notifications, unread}` |
| PUT | `/api/releases/notifications/read-all` | auth | `{success: true}`, registered **before** `{id}/read` |
| PUT | `/api/releases/notifications/{id}/read` | auth | `{success: true}` |

Auth routes (Breeze API stack, at the web root): `POST /register`, `POST /login`, `POST /logout`,
`POST /forgot-password`, `POST /reset-password`.

`POST /api/releases/track` body: accept `comic_vine_id`/`resource_type` and, during the transition, the
Express camelCase `comicVineId`/`resourceType` (map them in `TrackItemRequest::prepareForValidation`).

## Database schema

Unchanged from the scaffold migrations.

**tracked_items**: `id`, `user_id` (FK users, cascade), `comic_vine_id` string, `resource_type` enum
(volume, character, story_arc), `name`, `image` nullable, `publisher` nullable, `last_checked` timestamp
nullable, `latest_known_issue_id` nullable, timestamps. Unique `[user_id, comic_vine_id, resource_type]`.

**comic_notifications**: `id`, `user_id` (FK users, cascade), `type` enum (released_today, upcoming),
`title`, `message`, `resource_type` nullable, `comic_vine_id` nullable, `release_date` date nullable, `image`
json nullable, `read` boolean default false, timestamps. Indexes `[user_id, read]`, `user_id`. Named
`comic_notifications` so it doesn't collide with Laravel's `notifications` table.

## Backend files

```
app/
├── Console/Commands/CheckReleases.php      releases:check {--user=}
├── Exceptions/UpstreamApiException.php     base; ComicVine/Marvel/SuperHero/GoogleBooks subclasses → 502
├── Http/Controllers/
│   ├── Auth/                               Breeze API stack (JSON)
│   ├── SearchController.php                index, character, issue
│   ├── MarvelController.php                search, character, comic
│   ├── EnrichmentController.php            character, isbn, book
│   ├── ReleaseController.php               tracked, track, untrack, upcoming, check
│   └── NotificationController.php          index, markRead, markAllRead
├── Http/Requests/                          SearchRequest, MarvelSearchRequest, TrackItemRequest, BookSearchRequest
├── Models/                                 User, TrackedItem, ComicNotification
└── Services/                               ComicVineService, MarvelService, SuperHeroService,
                                            GoogleBooksService, ReleaseCheckerService
config/comic_vine.php                       Comic Vine key, base URL, cache TTLs (exists)
config/services.php                         marvel, superhero, google_books keys + cache TTLs
routes/api.php                              grouped: Search, Marvel, Enrichment, Releases, Notifications
routes/auth.php                             Breeze API auth routes
bootstrap/app.php                           statefulApi(), JSON exception rendering, schedule
```

- **Services**: one per upstream API, using Laravel's HTTP client. Each throws its own `UpstreamApiException`
  subclass and caches responses: searches 5 min, character/issue/comic details 30–60 min, enrichment 24 h.
  Bind as singletons in `AppServiceProvider`. `MarvelService` builds the `ts` + md5(`ts`+private+public)
  `hash` request signature and must have a unit test for it.
- **ReleaseCheckerService**: port of `api/services/releaseChecker.js`. `upcomingFor(User)`, `checkForUser(User)`,
  `checkAllUsers()`. Writes `ComicNotification` rows, updates `last_checked`/`latest_known_issue_id`.
- **Caching**: `CACHE_STORE=database` by default. Per-user `upcoming` cached 15 min; `check` clears it.
- **Exceptions** (`bootstrap/app.php`): `UpstreamApiException` → 502 `{error}`, `AuthenticationException` →
  401 `{error: "Unauthenticated"}`, `ModelNotFoundException` → 404 `{error}`, `ValidationException` → 422 as
  above, rate limits → 429.
- **Ownership**: tracked items and notifications are always queried through `$request->user()->...`, so
  another user's id gives 404.

## Frontend changes (`client/`)

1. **Keep** the current components and look (dark theme, `App.css`, `index.css`).
2. Add `src/lib/api.js` (see auth flow) and move every `fetch` in `App.jsx`, `ReleaseTracker.jsx` and
   `NotificationBell.jsx` onto it.
3. Add `src/auth/AuthContext.jsx` (loads `/api/session` on start; `login`, `register`, `logout`) and
   `LoginForm.jsx` / `RegisterForm.jsx` in the existing dark style. No router needed: add a "Sign in" view
   next to the existing Search / Release Tracker views.
4. When signed out: search works; Track buttons, the tracker and the notification bell show a sign-in prompt
   instead of calling auth-only endpoints.
5. Handle 401 from any auth-only call by clearing the user and showing the sign-in view.
6. Update `vite.config.js` proxy targets to Laravel (`/api`, `/sanctum` and the auth routes).
7. At cutover, delete the `toSnakeFields` / `LEGACY_FIELD_MAP` shim in `App.jsx`.

## Docker (target)

```
services:
  app:       PHP 8.4-fpm, Laravel API (pdo_pgsql), runs schedule:work for the daily job
  web:       nginx :8080; serves client/dist, proxies API + auth routes to app:9000
  postgres:  PostgreSQL 16, healthcheck
  client:    (dev profile only) Vite dev server :3000
```

Redis is left out. Add it only if the database cache or sessions become a bottleneck.

## Phases

One branch per phase (`feature/laravel-api-<phase>`), following the git flow below. Estimates are focused
working days.

| # | Phase | Est. |
|---|---|---|
| 0 | Create `develop` from `master`; merge `feature/additional-data-sources` into it | ¼ |
| 1 | **Remove Inertia**: drop `resources/js`, `HandleInertiaRequests`, Inertia/Ziggy packages, root React deps, Inertia web routes; switch Breeze to API stack; `statefulApi()`; `/api/user`; JSON exception rendering; auth feature tests | ¾ |
| 2 | **Data**: run migrations on Postgres and SQLite; check models, `$fillable`, casts, relations, factories; `migrate:fresh --seed` clean | ½ |
| 3 | **Comic Vine + release checker** services with `Http::fake()` unit tests | 1½ |
| 4 | **Marvel, SuperHero, Google Books** services with unit tests (Marvel signature, 503 without keys, 429 handling) | 1 |
| 5 | **Controllers, Form Requests, `routes/api.php`**; feature tests for every row of the contract table, including per-user isolation and the read-all route order | 1½ |
| 6 | **React**: `api.js`, AuthContext, sign-in/register views, signed-out states, 401 handling, proxy update; point dev at Laravel | 1 |
| 7 | **Scheduler**: `releases:check` command, daily 08:00 `withoutOverlapping()`; `schedule:list` check | ½ |
| 8 | **Docker**: php-fpm, nginx, postgres (+ dev client); healthchecks; `docker compose up --build` | ½–1 |
| 9 | **Cutover + cleanup**: remove the client shim, remove `api/` and its compose service, README, full end-to-end test | ½ |

Total ≈ 7–8 days. Phases 3 and 4 can run in parallel; phase 6 can start once phase 1 is merged.

## Verification

1. `php artisan test --parallel`: all unit and feature tests pass.
2. `curl "http://localhost:8080/api/search?query=batman&type=character&page=1"` → `{results,total,page,limit}`.
3. Register and sign in from the SPA; a session cookie is set and `/api/user` returns the user.
4. Signed in: track an item → 201 and a `tracked_items` row; it shows as "Tracking" and in the tracker.
5. Two users never see each other's tracked items or notifications (feature test + manual check).
6. Signed out: search works; tracker and bell prompt to sign in; no 401 errors in the console.
7. Same search twice → one upstream HTTP call (`Http::assertSentCount(1)` in tests).
8. `php artisan releases:check` creates notifications; `php artisan schedule:list` shows it daily at 08:00.
9. Marvel search with keys unset → 503 `{error: "Marvel API keys not configured"}`.
10. `docker compose up --build` → http://localhost:8080 works end to end.

## Key decisions

- **API + SPA over Inertia**: the SPA already speaks `/api/*`, so the frontend barely changes; Laravel never
  renders pages.
- **Same origin** for SPA and API, so Sanctum cookies work without CORS.
- **`X-XSRF-TOKEN` from the cookie** replaces the meta-tag `X-CSRF-TOKEN`.
- **Database cache, no Redis** until it's needed.
- **`comic_notifications`** table name avoids Laravel's built-in `notifications` table.
- **`read-all` registered before `{id}/read`** to avoid the route-segment clash.

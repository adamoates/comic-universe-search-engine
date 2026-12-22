# Laravel API Migration — Hermes Ticket Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:executing-plans to implement your ticket. You
> work on exactly one ticket (your kanban card). Steps use checkbox (`- [ ]`) syntax for tracking. Read the
> spec first; your ticket's **Interfaces** block tells you what neighboring tickets expect from you.

**Goal:** Replace the Express API with a Laravel 11 JSON API behind the existing React SPA, built ticket by
ticket by Hermes workers, with Claude as project manager and final reviewer.

**Architecture:** Laravel 11 serves JSON only (`routes/api.php` + Breeze API-stack auth) with Sanctum SPA
cookie auth; the React app in `client/` stays a standalone Vite SPA on the same origin. Upstream APIs (Comic
Vine, Marvel, SuperHero, Google Books) sit behind one service class each, cached in the database store.

**Tech Stack:** PHP 8.4, Laravel 11.50, Sanctum 4, Breeze 2 (API stack), Pest 4, SQLite (tests/dev) and
PostgreSQL 16 (Docker), React 19.3, Vite 8, Vitest, nginx, Forgejo Actions.

**Spec:** `docs/superpowers/specs/2026-12-22-laravel-api-migration.md`. The API contract table there is
binding: same URLs, methods, status codes and JSON shapes as the Express code in `api/`.

---

## How the work flows

```
Claude (PM) ──writes/loads cards──► Hermes kanban board "comic-laravel"
                                        │ dispatcher hands a ready card to its assignee profile
                                        ▼
                     Hermes worker (profile + model below), in a git worktree of
                     /workspace/comic-universe-search-engine, branch hermes/<ticket-id>
                                        │ TDD per ticket, commits on its branch, completes card
                                        ▼
                     reviewer profile: first-pass review against the ticket ──► request-changes ↺
                                        │ approve
                                        ▼
                     Claude gate: reads diff, runs full suite on the Mac, merges into develop,
                     pushes to Forgejo (origin) ──► Forgejo Actions CI ──► GitHub push mirror
```

- **Hermes never pushes and holds no Forgejo or GitHub credentials.** Its branches live in the clone; Claude
  merges and pushes.
- A ticket is **done** only when Claude has merged it and CI on `develop` is green.
- A ticket that fails twice (`kanban.failure_limit` 2) is re-assigned one tier up: local engineer →
  `architect` (Claude Sonnet) → Claude PM does it in-session.

### Models and roles

| Role | Hermes profile | Model (provider) | Used for |
|---|---|---|---|
| Project manager, final gate | — (Claude Code session) | Claude Opus 5.5 | Prereqs, card creation, merges, unblocking, browser checks |
| Architect | `architect` | `claude-sonnet-5-5` (anthropic) | Auth, exception layer, release-checker port, Docker |
| Backend engineer | `engineer` | `qwen4` (lmstudio, MacBook Pro) | Service ports, controllers, command |
| Data engineer | `data-engineer` | `qwen4` (lmstudio, MacBook Pro) | Models, migrations, factories |
| Frontend engineer | `frontend-engineer` | `qwen4` (lmstudio, MacBook Pro) | React tickets |
| Reviewer | `reviewer` | `qwen/qwen3.6-35b-a3b` (lmstudio, Mac mini) | First-pass review of every card |
| Fallback | any | `qwen3-coder` (ollama, Mac :11434) | When LM Studio is down or busy |

Qwen4 (`qwen4-35b-a3b-mlx`, loaded in LM Studio as `qwen4`, 131k context) runs on the MacBook Pro and is
the strongest local model, so it does all local writing work. Always use the loaded name `qwen4`: the long
model key can make LM Studio load a second 60 GB copy. The reviewer stays on the Mac mini's `qwen3.6` so
reviews come from a different model and the two machines share the load.

Not used: the k3s LiteLLM models (`qwen2.5-instruct:1.5b`, `llama3.2:3b`) are too small for code work.
The profiles' current defaults (`qwen/qwen3-coder-30b`, `qwen/qwen3.8-27b`) are not served by LM Studio
today, so P2 re-pointed them (done 2026-12-22).

---

## Global Constraints

- PHP `8.4`; Laravel `^11.31` (installed 11.50.0); Pest `^4.4`; Node 22; React `19.3`; Vite `8`.
- Error body is always `{ "error": "<message>" }`; validation is 422 `{ "error": "<first message>", "errors": {...} }`.
- Response shapes, status codes and messages are copied from `api/routes/*.js`; when a ticket says "port",
  match the Express output byte-for-byte in field names (including camelCase where Express used it, e.g.
  `issueNumber`, `storeDate`, `isUpcoming` in `/api/releases/upcoming`).
- Every upstream request sends `User-Agent: ComicUniverseSearchEngine`.
- Tests never hit the network: `Http::preventStrayRequests()` in `tests/Pest.php`; use `Http::fake()`.
- Tests run on SQLite `:memory:`; `CACHE_STORE=array`, `SESSION_DRIVER=array` in `phpunit.xml`.
- Models define `$fillable`; never `$guarded = []`.
- New env vars go into `.env.example` in the same commit. Never commit `.env`.
- Commit format `type(scope): description`; migrations get their own `migration(...)` commit.
- Before completing a card: `php artisan test` passes and `./vendor/bin/pint --test` is clean for touched files.
  Frontend cards: `npm --prefix client run test` and `npm --prefix client run build` pass.

## Review Focus

1. **Another user's ids.** `DELETE /api/releases/track/{id}` and `PUT /api/releases/notifications/{id}/read`
   with an id owned by someone else must return 404, not 403 and not success. Pinned in T9, T10.
2. **Duplicate tracking.** Tracking the same `comic_vine_id` + `resource_type` twice must not 500 on the
   unique index; like Express it returns the existing item with 201 and creates no second row. Pinned in T9.
3. **Comic Vine story arcs.** `type=story_arc` must use `/story_arcs/?filter=name:<q>`, not `/search/` (which
   returns nothing). Pinned in T3.
4. **Upstream down or unkeyed.** Missing Marvel keys → 503 with the exact Express message; upstream 5xx or
   timeout → 502 `{error}`; Google Books 429 → 429. Never a Laravel HTML error page. Pinned in T1c, T5, T6.
5. **Signed-out SPA.** Search must work signed out, and auth-only widgets must not fire requests that 401 on
   page load. Pinned in T13.

---

## Prerequisites (Claude PM, before any card runs)

These change shared infrastructure, so Claude does them, each with the user's go-ahead.

### P1: Git flow base
- [ ] Create `develop` from `master`, merge `feature/additional-data-sources`, push `develop` to `origin` (Forgejo).
- [ ] Commit this plan and the spec on `develop`.

### P2: Hermes workspace and models
- [ ] `git clone git@mac-mini.tailda35b1.ts.net:adamoates/comic-universe-search-engine.git ~/Code/comic-universe-search-engine`, checkout `develop`. Hermes sees it as `/workspace/comic-universe-search-engine`.
- [ ] `hermes project create comic --repo /workspace/comic-universe-search-engine` (or the equivalent flags `hermes project create --help` shows); `hermes kanban boards create comic-laravel`; `boards set-default-workdir comic-laravel /workspace/comic-universe-search-engine`.
- [ ] Set `model.default` to `qwen4` in the engineer, data-engineer and frontend-engineer profiles and `qwen/qwen3.6-35b-a3b` in reviewer; add `qwen3-coder` on Ollama as `fallback`.

### P3: PHP inside the Hermes container
- [ ] Build `hermes-php:stable` from `FROM nousresearch/hermes-agent:stable` + `apt-get install php8.4-cli php8.4-sqlite3 php8.4-xml php8.4-mbstring php8.4-curl php8.4-zip unzip composer`; switch `~/hermes/docker-compose.yml` to it; restart.
- [ ] Verify: `docker exec hermes sh -c 'cd /workspace/comic-universe-search-engine && composer install && php artisan --version'`.

### P4: CI on Forgejo Actions
- [ ] Add `.forgejo/workflows/ci.yml` on `develop`: job `api` (`container: php:8.4-cli`, install `pdo_sqlite`, `composer install`, `php artisan test`), job `client` (node:22, `npm ci && npm run build && npm run test` in `client/`). Trigger on push to `develop` and `hermes/**`.
- [ ] Push; confirm the runner in k3s picks it up and both jobs are green (the API suite is red until T1a lands; mark `api` `continue-on-error` until then).

### P5: Smoke card
- [ ] Card `T0 — Hermes smoke test` (engineer): in a worktree, run `composer install` and `php artisan test`, write the summary into the card, change nothing. Proves dispatch, worktree, PHP and model wiring end to end.

---

## Ticket graph

```
T1a ─► T1b ─┬────────────────────────────► T9 ─► T10 ─► T11
     └► T1c ┤                               ▲
T2 ─────────┼──► T3 ─► T4 ──────────────────┘
            ├──► T5 ─┐
            └──► T6 ─┴─► T8
T3 ─► T7
T1b ─► T12 ─► T13
T9,T10,T11,T13 ─► T14 ─► T15
```

T2 runs alongside T1a. T3/T5/T6 run in parallel after T1c and T2. Frontend T12 starts once T1b is merged.

---

### Task T1a: Test environment and Inertia removal

**Card:** assignee `engineer` · model `qwen4` · parents: P5 · branch `hermes/t1a`

**Files:**
- Modify: `phpunit.xml`, `composer.json`, `package.json` (root), `bootstrap/app.php`, `routes/web.php`, `tests/Pest.php`
- Delete: `resources/js/`, `resources/views/app.blade.php`, `app/Http/Middleware/HandleInertiaRequests.php`, `app/Http/Controllers/ProfileController.php`, `app/Http/Requests/ProfileUpdateRequest.php`, `tests/Feature/ProfileTest.php`, `vite.config.js` (root), `tailwind.config.js`, `postcss.config.js`, `jsconfig.json`

**Interfaces:**
- Produces: a green `php artisan test` on SQLite `:memory:`; no Inertia/Ziggy packages; `routes/web.php` contains only `Route::get('/', fn () => ['status' => 'ok'])` and `require __DIR__.'/auth.php'`.

- [ ] **Step 1:** In `phpunit.xml` uncomment `DB_CONNECTION=sqlite` and `DB_DATABASE=:memory:`. Run `php artisan test`; expected: the Postgres "could not translate host name" errors are gone (remaining failures are Inertia page tests).
- [ ] **Step 2:** `composer remove inertiajs/inertia-laravel tightenco/ziggy`; delete the files listed above; remove `HandleInertiaRequests` and `AddLinkHeadersForPreloadedAssets` from `bootstrap/app.php`; replace root `package.json` with `{ "private": true }` (the SPA lives in `client/`).
- [ ] **Step 3:** In `tests/Pest.php` add `Http::preventStrayRequests()` in a global `beforeEach`. Delete Breeze tests that assert Inertia page renders (`screen can be rendered` tests); keep the auth behavior tests for T1b to convert.
- [ ] **Step 4:** Run `php artisan test` → PASS (all remaining tests). Run `php artisan route:list --compact` → no Inertia routes.
- [ ] **Step 5:** Commit `chore(app): remove Inertia scaffold and run tests on sqlite`.

### Task T1b: Sanctum SPA auth (JSON)

**Card:** assignee `architect` · model `claude-sonnet-5-5` · parents: T1a · branch `hermes/t1b`

**Files:**
- Create: `routes/api.php` (via `php artisan install:api`), `tests/Feature/Auth/SpaAuthTest.php`
- Modify: `bootstrap/app.php`, `routes/auth.php`, `app/Http/Controllers/Auth/*`, `config/sanctum.php`, `.env.example`
- Delete: Breeze email-verification and password-confirmation controllers, routes and tests (not in scope)

**Interfaces:**
- Produces: `POST /register` (201 + user JSON), `POST /login` (204), `POST /logout` (204), `POST /forgot-password` (200 `{status}`), `POST /reset-password` (200 `{status}`), `GET /api/user` (200 user | 401); middleware alias `auth:sanctum` usable in `routes/api.php`; `bootstrap/app.php` registers `api:` routing and `$middleware->statefulApi()`.
- `.env.example`: `SANCTUM_STATEFUL_DOMAINS=localhost:3000,localhost:8080`, `FRONTEND_URL=http://localhost:3000`.

- [ ] **Step 1: Write failing tests** in `SpaAuthTest.php`: `it('issues the csrf cookie')` → `GET /sanctum/csrf-cookie` 204 with `XSRF-TOKEN` cookie; `it('registers and returns the user')` → 201, `name`/`email` in JSON, user in DB; `it('logs in with valid credentials')` → 204 and `/api/user` then 200 with that email; `it('rejects bad credentials')` → 422 with `error`; `it('returns 401 json for guests on /api/user')` → 401 `{error: "Unauthenticated"}`; `it('logs out')` → 204 then `/api/user` 401. Use `$this->withHeader('Referer', 'http://localhost:3000')` so Sanctum treats requests as stateful.
- [ ] **Step 2:** Run `php artisan test --filter=SpaAuthTest` → FAIL.
- [ ] **Step 3:** `php artisan install:api`; add `statefulApi()`; make the Breeze controllers return the JSON/204 responses above instead of redirects; add `Route::middleware('auth:sanctum')->get('/user', fn (Request $r) => $r->user())` to `routes/api.php` under a `// Auth` header. The 401 JSON body comes from T1c; until then assert only the status here and add the body assertion in T1c.
- [ ] **Step 4:** Run `php artisan test` → PASS. `php artisan route:list --compact` shows the routes above.
- [ ] **Step 5:** Commit `feat(auth): sanctum spa cookie auth with json breeze endpoints`.

### Task T1c: Exception layer and JSON error shape

**Card:** assignee `architect` · model `claude-sonnet-5-5` · parents: T1a · branch `hermes/t1c`

**Files:**
- Create: `app/Exceptions/UpstreamApiException.php`, `app/Exceptions/UpstreamNotConfiguredException.php`, `app/Exceptions/UpstreamRateLimitedException.php`, `tests/Feature/ErrorShapeTest.php`
- Modify: `bootstrap/app.php`

**Interfaces:**
- Produces:
  - `class UpstreamApiException extends RuntimeException` — `__construct(string $publicMessage, ?Throwable $previous = null)`; rendered as 502 `{error: $publicMessage}`.
  - `class UpstreamNotConfiguredException extends UpstreamApiException` → 503.
  - `class UpstreamRateLimitedException extends UpstreamApiException` → 429.
  - For every `api/*` request: `AuthenticationException` → 401 `{error: "Unauthenticated"}`; `ModelNotFoundException`/`NotFoundHttpException` → 404 `{error: "Not found"}` unless the controller supplies a message; `ValidationException` → 422 `{error: <first message>, errors}`; any other `Throwable` → 500 `{error: "Server error"}` (no stack trace when `APP_DEBUG=false`).

- [ ] **Step 1: Write failing tests** using throwaway routes registered inside the test (`Route::get('/api/_t/upstream', fn () => throw new UpstreamApiException('Failed to fetch from Comic Vine'))` etc.): assert 502/503/429/401/404/422/500 with exactly `{error: ...}` bodies (422 also has `errors`).
- [ ] **Step 2:** Run → FAIL. **Step 3:** Implement the classes and `->withExceptions()` rendering (`$exceptions->shouldRenderJsonWhen(fn ($r) => $r->is('api/*') || $r->expectsJson())` plus `render()` callbacks). **Step 4:** Run `php artisan test` → PASS; also re-assert the 401 body in `SpaAuthTest` if T1b is merged.
- [ ] **Step 5:** Commit `feat(api): typed upstream exceptions and consistent json error shape`.

### Task T2: Models, relations, factories

**Card:** assignee `data-engineer` · model `qwen4` · parents: P5 (runs alongside T1a) · branch `hermes/t2`

**Files:**
- Modify: `app/Models/TrackedItem.php`, `app/Models/ComicNotification.php`, `app/Models/User.php`, `database/factories/*`
- Create: `tests/Unit/Models/TrackedItemTest.php`, `tests/Unit/Models/ComicNotificationTest.php`

**Interfaces:**
- Produces: `User::trackedItems(): HasMany`, `User::comicNotifications(): HasMany`; `ComicNotification::scopeUnread(Builder $q): Builder`; factory states `TrackedItemFactory::volume()`, `::character()`, `::storyArc()`, `ComicNotificationFactory::read()`, `::upcoming()`, `::releasedToday()`. `TrackedItem` JSON includes `id, user_id, comic_vine_id, resource_type, name, image, publisher, last_checked, latest_known_issue_id, created_at, updated_at`.

- [ ] **Step 1: Write failing tests:** migrations run on SQLite; creating two `TrackedItem`s with the same `user_id+comic_vine_id+resource_type` throws `UniqueConstraintViolationException`; same item for a different user is allowed; deleting a user cascades both tables; `ComicNotification::unread()` returns only `read=false`; `image` round-trips as an array; `release_date` casts to a date.
- [ ] **Step 2:** Run → FAIL where relations/scopes/states are missing. **Step 3:** Add what's missing (no migration edits unless a test proves a schema bug; then a **new** migration in its own commit). **Step 4:** `php artisan migrate:fresh --seed` clean on SQLite; `php artisan test` → PASS.
- [ ] **Step 5:** Commit `feat(models): relations, scopes and factory states for tracking`.

### Task T3: ComicVineService

**Card:** assignee `engineer` · model `qwen4` · parents: T1c, T2 · branch `hermes/t3`

**Files:**
- Create: `app/Services/ComicVineService.php`, `tests/Unit/Services/ComicVineServiceTest.php`
- Modify: `app/Providers/AppServiceProvider.php` (singleton), `config/comic_vine.php` (add `'user_agent'`)

**Interfaces:**
- Consumes: `UpstreamApiException` (T1c), `config('comic_vine.*')`.
- Produces (all return decoded arrays; all throw `UpstreamApiException` on HTTP error/timeout, `UpstreamNotConfiguredException` when the key is empty):
  - `search(string $query, string $type, int $page): array` → `['results' => array, 'total' => int, 'page' => int, 'limit' => 20]`; `$type` ∈ `character, issue, volume, story_arc`.
  - `character(int $id): array`, `issue(int $id): array` — the `results` object, same `field_list`s as `api/routes/index.js`.
  - `volumeIssues(int $id): array`, `characterIssues(int $id): array`, `storyArcIssues(int $id): array`, `issueDetail(int $id): array` — same paths (`/volume/4050-{id}/`, `/character/4005-{id}/`, `/story_arc/4045-{id}/`, `/issue/4000-{id}/`) and `field_list`s as `api/services/releaseChecker.js`.
- Caching keys `cv:search:{type}:{md5(query)}:{page}` (TTL `cache_ttl.search`), `cv:character:{id}`/`cv:issue:{id}` (`detail`/`issue`), issue-list calls `detail`.

- [ ] **Step 1: Write failing tests:** search sends `/search/?query=batman&resources=character&limit=20&offset=20&format=json&api_key=…` for page 2 and returns the four keys; `story_arc` hits `/story_arcs/` with `filter=name:batman` and never `/search/`; same search twice → `Http::assertSentCount(1)`; upstream 500 → `UpstreamApiException` with message `Failed to fetch from Comic Vine`; empty key → `UpstreamNotConfiguredException`; every request has the `User-Agent` header.
- [ ] **Step 2:** Run → FAIL. **Step 3:** Implement with `Http::baseUrl()->timeout(config('comic_vine.timeout'))->withHeaders([...])`. **Step 4:** `php artisan test` → PASS.
- [ ] **Step 5:** Commit `feat(services): comic vine client with caching`.

### Task T4: ReleaseCheckerService

**Card:** assignee `architect` · model `claude-sonnet-5-5` · parents: T3 · branch `hermes/t4`

**Files:**
- Create: `app/Services/ReleaseCheckerService.php`, `tests/Unit/Services/ReleaseCheckerServiceTest.php`

**Interfaces:**
- Consumes: `ComicVineService` (T3), models (T2).
- Produces:
  - `upcomingFor(TrackedItem $item): array` — list of `['id','name','issueNumber','storeDate','coverDate','image','deck','volume','isUpcoming','trackedItemId','trackedItemName']`, newest first, last 10 issues only, issues without any date dropped; upstream failure for the item → `[]` (logged, not thrown).
  - `checkForUser(User $user): Collection<ComicNotification>` — the notifications it created.
  - `checkAllUsers(): int` — total notifications created.
- Rules ported from `checkForNewReleases()`: notify when `releaseDate >= today` and `issue.id != latest_known_issue_id`; `type` = `released_today` if the date is today, else `upcoming`; `title` = `"{name} #{issueNumber|?}"`; messages `New release today from "{item}"!` / `Upcoming release on {date} from "{item}"`; then set `last_checked=now()` and `latest_known_issue_id` = newest issue id (only `last_checked` when no issues).

- [ ] **Step 1: Write failing tests** with `Http::fake()` fixtures and `$this->travelTo('2026-12-22')`: volume, character and story-arc items each read the right list key (`issues` / `issue_credits` / `issues`); only the last 10 are detailed; sort is newest first; today → `released_today`, future → `upcoming`, past → nothing; second run with no new issue creates nothing; a failing item doesn't stop the others; user A's check never writes user B's notifications.
- [ ] **Step 2:** Run → FAIL. **Step 3:** Implement. **Step 4:** `php artisan test` → PASS.
- [ ] **Step 5:** Commit `feat(services): port release checker to eloquent`.

### Task T5: MarvelService

**Card:** assignee `engineer` · model `qwen4` · parents: T1c, T2 · branch `hermes/t5`

**Files:**
- Create: `app/Services/MarvelService.php`, `tests/Unit/Services/MarvelServiceTest.php`
- Modify: `config/services.php` (`marvel.public_key`, `marvel.private_key`), `.env.example`, `AppServiceProvider`

**Interfaces:**
- Produces: `search(string $query, string $type, int $page): array` (`$type` ∈ `character, comic, series` → `searchCharacters/searchComics/searchSeries` behavior), `character(int $id): ?array`, `comic(int $id): ?array`, `isConfigured(): bool`. Output objects match `normalizeCharacter` / `normalizeComic` / the series mapper in `api/services/marvelService.js` field for field (`deck`, `image.small_url`, `image.medium_url`, `publisher.name = "Marvel"`, `source = "marvel"`, comics add `issue_number, cover_price "$x.xx", page_count, person_credits, store_date`).
- Unconfigured → `UpstreamNotConfiguredException('Marvel API keys not configured')`.

- [ ] **Step 1: Write failing tests:** request carries `ts`, `apikey`, and `hash === md5(ts.private.public)` (freeze time); character normalization fixture; comic `cover_price` `$3.99` from `printPrice`; `store_date` from `onsaleDate` sliced to 10 chars; unknown id (empty results) → `null`; missing keys → the 503 exception message above; same search twice → one request.
- [ ] **Step 2–4:** FAIL → implement → `php artisan test` PASS.
- [ ] **Step 5:** Commit `feat(services): marvel api client`.

### Task T6: SuperHeroService and GoogleBooksService

**Card:** assignee `engineer` · model `qwen4` · parents: T1c, T2 · branch `hermes/t6`

**Files:**
- Create: `app/Services/SuperHeroService.php`, `app/Services/GoogleBooksService.php`, `tests/Unit/Services/SuperHeroServiceTest.php`, `tests/Unit/Services/GoogleBooksServiceTest.php`
- Modify: `config/services.php` (`google_books.key`), `.env.example`

**Interfaces:**
- `SuperHeroService::enrich(string $name): ?array` → `['id','name','powerstats','appearance','biography','connections','image']`; matches on `name` or `biography.fullName`, case-insensitive substring; `all.json` cached 24 h (`Cache::remember`).
- `GoogleBooksService::searchByTitle(string $title): array` (`q="{title}+comics"`, `maxResults=10`, `printType=books`, `key` only when set) and `lookupByIsbn(string $isbn): ?array`; items normalized exactly like `normalize()` in `api/services/googleBooksService.js` (camelCase keys `googleId, publishedDate, pageCount, listPrice, retailPrice, previewLink, thumbnail`, `isbn.isbn_10/isbn_13`). Retries 429 twice (`Http::retry(3, fn ($n) => $n * 1000, fn ($e) => $e->response?->status() === 429)`), then throws `UpstreamRateLimitedException('Google Books rate limit exceeded. Set GOOGLE_BOOKS_API_KEY in .env to increase the limit.')`.

- [ ] **Step 1: Write failing tests** for each bullet (full-name match, null on no match, one `all.json` fetch for two enrich calls, ISBN normalization, key param only when configured, 429×3 → rate-limit exception, 429 then 200 → success).
- [ ] **Step 2–4:** FAIL → implement → PASS. **Step 5:** Commit `feat(services): superhero and google books enrichment clients`.

### Task T7: SearchController

**Card:** assignee `engineer` · model `qwen4` · parents: T3 · branch `hermes/t7`

**Files:**
- Create: `app/Http/Controllers/SearchController.php`, `app/Http/Requests/SearchRequest.php`, `tests/Feature/Api/SearchTest.php`
- Modify: `routes/api.php` (`// Search` group, public)

**Interfaces:**
- Routes: `GET /api/search`, `GET /api/characters/{id}`, `GET /api/issues/{id}` (`{id}` constrained `[0-9]+`).
- `SearchRequest`: `query` required string max 200 (trimmed); `type` in `character,issue,volume,story_arc` default `character`; `page` integer ≥ 1 default 1. Messages copied from Express: `query is required`, `query is too long (max 200 chars)`, `Invalid type. Allowed: character, issue, volume, story_arc`, `page must be a positive integer`.

- [ ] **Step 1: Write failing tests** (mock `ComicVineService` with `$this->mock()`): each validation message at 422 in `error`; success returns the service array unchanged; character/issue pass through; non-numeric id → 404; service throwing `UpstreamApiException('Failed to fetch character')` → 502 with that message.
- [ ] **Step 2–4:** FAIL → implement → PASS + `route:list`. **Step 5:** Commit `feat(api): search, character and issue endpoints`.

### Task T8: Marvel and Enrichment controllers

**Card:** assignee `engineer` · model `qwen4` · parents: T5, T6 · branch `hermes/t8`

**Files:**
- Create: `app/Http/Controllers/MarvelController.php`, `app/Http/Controllers/EnrichmentController.php`, `app/Http/Requests/MarvelSearchRequest.php`, `app/Http/Requests/BookSearchRequest.php`, `tests/Feature/Api/MarvelTest.php`, `tests/Feature/Api/EnrichmentTest.php`
- Modify: `routes/api.php` (`// Marvel`, `// Enrichment` groups, public)

**Interfaces:**
- Routes and responses exactly as the spec's contract rows for `/api/marvel/*` and `/api/enrich/*`. Messages from `api/routes/marvel.js` and `enrichment.js`: `Character not found`, `Comic not found`, `Character not found in SuperHero API`, `No book found for that ISBN`, `Valid ISBN-10 or ISBN-13 required` (ISBN = 10 or 13 digits, last may be `X`), `Valid character name is required (max 100 chars)`, `title query param is required`, `title is too long (max 200 chars)`; Marvel `type` ∈ `character, comic, series`.

- [ ] **Step 1: Write failing tests** for each status code in the contract rows (200, 400→422 mapping per spec, 404, 429, 502, 503) with mocked services.
- [ ] **Step 2–4:** FAIL → implement → PASS. **Step 5:** Commit `feat(api): marvel and enrichment endpoints`.

### Task T9: ReleaseController and tracking

**Card:** assignee `engineer` · model `qwen4` · parents: T1b, T4 · branch `hermes/t9`

**Files:**
- Create: `app/Http/Controllers/ReleaseController.php`, `app/Http/Requests/TrackItemRequest.php`, `tests/Feature/Api/ReleasesTest.php`
- Modify: `routes/api.php` (`// Releases` group, `auth:sanctum`)

**Interfaces:**
- Consumes: `ReleaseCheckerService` (T4).
- `GET /api/releases/tracked` → `{tracked: TrackedItem[]}` (user's, newest first); `POST /api/releases/track` → 201 item; `DELETE /api/releases/track/{id}` → `{success: true}`; `GET /api/releases/upcoming` → `{releases: [...]}` (merge of `upcomingFor()` for each item, newest first, cached per user 15 min under `releases:upcoming:{userId}`); `POST /api/releases/check` → `{checked: <tracked count>, newReleases: <created count>, releases: ComicNotification[]}` (Express shape) and forgets the upcoming cache.
- `TrackItemRequest`: accepts `comic_vine_id|comicVineId` (string/int, cast to string), `resource_type|resourceType` ∈ `volume, character, story_arc`, `name` required max 255, `image` nullable string (or object → its `medium_url`/`small_url`), `publisher` nullable string; camelCase mapped in `prepareForValidation()`. Messages copied from Express: missing fields → 422 `comicVineId, resourceType, and name are required`; bad type → `Invalid resourceType. Allowed: volume, character, story_arc`.

- [ ] **Step 1: Write failing tests:** guest → 401 on all five; track → 201 and row with the user's id; camelCase body works; duplicate → 201 with the same `id` and still one row; tracked list only shows own items; deleting another user's item → 404 `Tracked item not found` and row survives; upcoming uses the cache (service called once for two requests); check clears it.
- [ ] **Step 2–4:** FAIL → implement → PASS. **Step 5:** Commit `feat(api): per-user release tracking endpoints`.

### Task T10: NotificationController

**Card:** assignee `engineer` · model `qwen4` · parents: T9 · branch `hermes/t10`

**Files:**
- Create: `app/Http/Controllers/NotificationController.php`, `tests/Feature/Api/NotificationsTest.php`
- Modify: `routes/api.php` (`// Notifications` group, `auth:sanctum`; `read-all` registered before `{id}/read`)

**Interfaces:**
- `GET /api/releases/notifications` → `{notifications: ComicNotification[] (newest first, max 100 like Express), unread: int}` (unread counts all unread, not just the 100); `PUT .../{id}/read` → `{success: true}`; `PUT .../read-all` → `{success: true}`.

- [ ] **Step 1: Write failing tests:** guest 401; list is own-only with correct `unread`; marking another user's id → 404 `Notification not found`; `read-all` is not captured by `{id}` (assert it marks all, and `route:list` order); `read-all` touches only the caller's rows.
- [ ] **Step 2–4:** FAIL → implement → PASS. **Step 5:** Commit `feat(api): notification endpoints`.

### Task T11: releases:check command and schedule

**Card:** assignee `engineer` · model `qwen4` · parents: T4 · branch `hermes/t11`

**Files:**
- Create: `app/Console/Commands/CheckReleases.php`, `tests/Feature/Console/CheckReleasesTest.php`
- Modify: `routes/console.php` or `bootstrap/app.php` (`->withSchedule()`)

**Interfaces:**
- Signature `releases:check {--user= : Only check this user id}`; prints `Created {n} notification(s).`; exit 0; unknown `--user` → error line, exit 1. Scheduled `dailyAt('08:00')->withoutOverlapping()`.

- [ ] **Step 1: Write failing tests:** `$this->artisan('releases:check')->expectsOutput(...)->assertExitCode(0)` with the service mocked; `--user` passes only that user; unknown user exits 1; `Schedule` contains the event at `0 8 * * *`.
- [ ] **Step 2–4:** FAIL → implement → PASS; `php artisan schedule:list` shows it. **Step 5:** Commit `feat(console): daily releases:check command`.

### Task T12: SPA api client

**Card:** assignee `frontend-engineer` · model `qwen4` · parents: T1b · branch `hermes/t12`

**Files:**
- Create: `client/src/lib/api.js`, `client/src/lib/api.test.js`
- Modify: `client/package.json` (add `vitest`, `jsdom`; script `"test": "vitest run"`), `client/vite.config.js` (proxy `/api`, `/sanctum`, `/login`, `/logout`, `/register`, `/forgot-password`, `/reset-password` to `process.env.API_URL ?? "http://app:4000"`), `client/src/App.jsx`, `client/src/components/ReleaseTracker.jsx`, `client/src/components/NotificationBell.jsx`

**Interfaces:**
- Produces: `apiGet(path, {signal}?)`, `apiPost(path, body?)`, `apiPut(path, body?)`, `apiDelete(path)`, `ensureCsrfCookie()`, `class ApiError extends Error { status: number; errors?: object }`. Mutating calls call `ensureCsrfCookie()` once (when no `XSRF-TOKEN` cookie), then send `X-XSRF-TOKEN: decodeURIComponent(cookie)`, `Accept: application/json`, `credentials: "same-origin"`. Non-2xx → throws `ApiError(data.error || \`Request failed (${status})\`)`.
- The meta-tag `X-CSRF-TOKEN` code and `csrfToken()` helpers are removed from all three components.

- [ ] **Step 1: Write failing Vitest tests** (stub `global.fetch`): GET sends `credentials: "same-origin"` and `Accept`; POST without cookie calls `/sanctum/csrf-cookie` first; POST with cookie sends decoded `X-XSRF-TOKEN`; 422 body `{error:"x"}` → `ApiError` message `x`, status 422; abort signal is passed through.
- [ ] **Step 2–4:** FAIL → implement → move every `fetch` in the three components onto the helpers → `npm --prefix client run test` and `run build` PASS. Behavior against the current Express API must not change (Express ignores the header).
- [ ] **Step 5:** Commit `feat(client): shared api client with sanctum xsrf handling`.

### Task T13: SPA sign-in and signed-out states

**Card:** assignee `frontend-engineer` · model `qwen4` · parents: T12 · branch `hermes/t13`

**Files:**
- Create: `client/src/auth/AuthContext.jsx`, `client/src/auth/LoginForm.jsx`, `client/src/auth/RegisterForm.jsx`, `client/src/auth/AuthContext.test.jsx`
- Modify: `client/src/main.jsx` (wrap in `AuthProvider`), `client/src/App.jsx`, `client/src/App.css`, `client/package.json` (add `@testing-library/react`)

**Interfaces:**
- `AuthProvider` + `useAuth(): { user, loading, login(email, password), register(name, email, password, password_confirmation), logout() }`; on mount `apiGet('/api/user')`, 401 → `user = null` (no console error).
- New `view === "auth"` beside `search` / `tracker`; header button "Sign in" / user name + "Sign out". Forms reuse the dark theme classes and show `error` from `ApiError`.
- Signed out: search works; Track buttons open the sign-in view; tracker tab and bell show "Sign in to track releases"; `fetchTracked`/`fetchNotifications` are **not called**. Any `ApiError` with status 401 from an auth-only call → `user = null`, view `auth`.

- [ ] **Step 1: Write failing tests:** provider resolves `user=null` on 401 without throwing; `login` posts then refetches the user; `logout` clears it.
- [ ] **Step 2–4:** FAIL → implement → tests and build PASS.
- [ ] **Step 5:** Commit `feat(client): sign-in, register and signed-out states`. Claude verifies the UI in the browser at the gate.

### Task T14: Docker stack

**Card:** assignee `architect` · model `claude-sonnet-5-5` · parents: T9, T10, T11, T13 · branch `hermes/t14`

**Files:**
- Create: `docker/php/Dockerfile` (php:8.4-fpm, pdo_pgsql, pdo_sqlite, composer, `schedule:work` via a second process or a `scheduler` service), `docker/nginx/default.conf`, `client/Dockerfile.prod` (build stage → `dist`)
- Modify: `docker-compose.yml`, `.env.example` (`DB_CONNECTION=pgsql`, `DB_HOST=postgres`, …)

**Interfaces:**
- Services `app` (php-fpm :9000), `scheduler` (same image, `php artisan schedule:work`), `web` (nginx :8080: `/api/`, `/sanctum/`, `/login`, `/logout`, `/register`, `/forgot-password`, `/reset-password`, `/up` → `app:9000`; everything else → SPA `dist` with `try_files $uri /index.html`), `postgres` (16, healthcheck `pg_isready`), `client` (profile `dev`, Vite :3000, `API_URL=http://web:8080`). Old `api` service removed from compose (the `api/` folder stays until T15).

- [ ] **Step 1:** `docker compose up -d --build` → all services healthy. **Step 2:** `docker compose exec app php artisan migrate --force` succeeds. **Step 3:** `curl -s localhost:8080/up` 200; `curl -s "localhost:8080/api/search?query=batman&type=character&page=1"` has `results,total,page,limit`; `curl localhost:8080/` returns the SPA `index.html`. **Step 4:** Commit `chore(docker): php-fpm, nginx, postgres and scheduler services`.

### Task T15: Cutover and cleanup

**Card:** assignee `engineer` · model `qwen4` · parents: T14 · branch `hermes/t15` · **Claude runs the end-to-end check**

**Files:**
- Delete: `api/`, `client/Dockerfile` (dev image replaced by compose `client` service config if needed)
- Modify: `client/src/App.jsx` (remove `LEGACY_FIELD_MAP` / `toSnakeFields`), `README.md`, `.forgejo/workflows/ci.yml` (drop `continue-on-error`)

- [ ] **Step 1:** Remove the shim; `npm --prefix client run test && npm --prefix client run build` PASS. **Step 2:** Delete `api/`; `php artisan test` PASS. **Step 3:** README: setup with `docker compose up`, env vars, `php artisan test`, `releases:check`. **Step 4:** Commit `chore(app): retire express api and legacy field shim`.
- [ ] **Step 5 (Claude):** Run the spec's Verification list 1–10 against `http://localhost:8080`, two browser users for isolation; file any failure as a new card.

---

## Card template (what Claude loads into Hermes)

```bash
hermes kanban --board comic-laravel create "T3 — ComicVineService" \
  --assignee engineer --model qwen4 --provider lmstudio \
  --project comic --workspace worktree --branch hermes/t3 \
  --parent <T1c-id> --parent <T2-id> \
  --max-runtime 2h --max-retries 2 --goal --goal-max-turns 120 \
  --idempotency-key comic-laravel:T3 \
  --body-file - <<'EOF'
Ticket T3 in docs/superpowers/plans/2026-12-22-laravel-api-hermes-tickets.md.
Spec: docs/superpowers/specs/2026-12-22-laravel-api-migration.md.
Do only this ticket, on branch hermes/t3, following its steps (TDD, Global Constraints).
Done = php artisan test passes + pint clean + one commit with the ticket's message.
Finish with request-review; put the test summary and any deviations in your completion summary.
Do not push. Do not edit files outside the ticket's Files list without saying why.
EOF
```

Reviewer pass: after `request-review`, Claude adds a `reviewer` card per ticket (`--parent <ticket>`, same
worktree, read-only instructions: check the diff against the ticket's Interfaces, tests and Review Focus,
then `request-changes` with specifics or approve).

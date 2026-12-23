# release-alerts: tickets

Conventions: Pest/PHPUnit style as in the existing `tests/`; use `Http::fake()` for Comic Vine, never real calls; `Cache::flush()` in setUp for cache-dependent tests. Run `php artisan test` and `./vendor/bin/pint --test <changed php files>`.

## Ticket F1: Notification type string and dedupe index
Kind `data`, size s, deps none.
- **Files**: create `database/migrations/2026_12_23_000000_relax_comic_notifications_type.php`; create `tests/Feature/Migrations/ComicNotificationsDedupeTest.php`.
- **Interfaces**: produces `comic_notifications.type` as string(32) accepting `new_this_week`, and unique index `comic_notifications_dedupe_unique` on `(user_id, type, resource_type, comic_vine_id)`. Consumed by F3.
- **Steps**:
  1. Test `inserts a new_this_week notification`: `ComicNotification::create([... 'type' => 'new_this_week' ...])` succeeds.
  2. Test `rejects a duplicate row`: creating the same `(user_id, type, resource_type='issue', comic_vine_id)` twice throws `QueryException`; the same issue for another user, or with type `upcoming`, succeeds.
  3. Write the migration: delete duplicate rows keeping the lowest id per key, change `type` to `string('type', 32)->change()`, add the unique index; `down()` drops the index (leave the column a string).
  4. Run the full suite on sqlite.
- **Commit**: `feat(db): allow new_this_week notifications and dedupe index`

## Ticket F2: New-this-week query in ReleaseCheckerService
Kind `backend`, size m, deps none.
- **Files**: modify `app/Services/ReleaseCheckerService.php`; modify `tests/Unit/Services/ReleaseCheckerServiceTest.php`.
- **Interfaces**: produces `ReleaseCheckerService::newThisWeekFor(TrackedItem $item): array` returning a `list<Release>` per the spec's Release shape (empty for non-volume items, including characters and story arcs, without any HTTP call), and `ReleaseCheckerService::newThisWeek(User $user): array` merging all of the user's volumes, sorted by `releaseDate` desc then `id` desc. Both use `volumeIssues()` + `issueDetail()` for the last 10 issues; a failing volume or issue is logged and skipped. Consumed by F3 and F4.
- **Steps** (tests first, `Carbon::setTestNow('2026-12-23')`):
  1. `includes store date 2026-12-17 and 2026-12-23`, `excludes 2026-12-16 and 2026-12-24`.
  2. `uses cover date when store date is null`, `ignores issues with no dates`.
  3. `skips character and story_arc items with no HTTP request` (`Http::assertNothingSent()`).
  4. `returns [] when one issue detail fails and keeps the others`; `returns [] for a volume whose issue list fails`.
  5. `volumeName falls back to the tracked item name`; `name falls back to volume name`.
  6. `merges volumes newest first`.
  7. Implement; share the date-pick helper with `upcomingFor()` only if that doesn't change its output.
- **Commit**: `feat(releases): find issues released in the last 7 days`

## Ticket F3: Create new_this_week notifications in the check
Kind `backend`, size m, deps F1, F2.
- **Files**: modify `app/Services/ReleaseCheckerService.php` (`checkForUser` only); modify `tests/Unit/Services/ReleaseCheckerServiceTest.php`; modify `tests/Feature/Console/CheckReleasesTest.php`.
- **Interfaces**: consumes `newThisWeek()` (F2) and the unique index (F1). `checkForUser(User): Collection<ComicNotification>` additionally contains the `new_this_week` rows created in this run. `releases:check` output stays `Created N notification(s).`.
- **Steps**:
  1. `creates one new_this_week notification per issue` with the spec's title/message/release_date/image/resource_type values.
  2. `running twice creates none the second time` (count stays equal, second return is empty).
  3. `skips an issue the user already has an upcoming or released_today notification for`.
  4. `does not notify user B about user A's tracked volume` (two users, one volume tracked by A only).
  5. `releases:check counts both kinds` in the console test: exit 0, output `Created 2 notification(s).`.
  6. Implement as a second pass after the existing loop; check existence by `(user_id, resource_type='issue', comic_vine_id)` across types, and catch `UniqueConstraintViolationException` to treat a race as already notified. Existing tests must still pass unchanged.
- **Commit**: `feat(releases): notify about issues released this week`

## Ticket F4: GET /api/releases/new-this-week
Kind `backend`, size s, deps F2.
- **Files**: modify `app/Http/Controllers/ReleaseController.php`; modify `routes/api.php` (inside the existing `auth:sanctum` releases group); modify `tests/Feature/Api/ReleasesTest.php`.
- **Interfaces**: consumes `ReleaseCheckerService::newThisWeek()`. Produces the route and the contract in the spec. Cache key `releases:new-this-week:{user_id}`, 900 s; `track`, `untrack` and `check` also forget it.
- **Steps**:
  1. `guest gets 401 {"error":"Unauthenticated"}` with and without `Accept: application/json`.
  2. `returns {releases: []} for a user with no tracked volumes` (no HTTP sent).
  3. `returns the spec's Release fields for a tracked volume` (assert exact keys and values).
  4. `only shows the signed-in user's volumes`.
  5. `is cached` (second request makes no new HTTP call); `track, untrack and check clear it`.
  6. Implement.
- **Commit**: `feat(api): add GET /api/releases/new-this-week`

## Ticket F5: "New this week" section in the releases page
Kind `frontend`, size s, deps F4, frontend true.
- **Files**: modify `client/src/components/ReleaseTracker.jsx`; modify `client/src/App.css`; create `client/src/components/ReleaseTracker.test.jsx`.
- **Interfaces**: consumes `GET /api/releases/new-this-week` via `apiGet` (`{releases: Release[]}`). `ReleaseTracker` props unchanged; the section is rendered above the tabs.
- **Steps** (Vitest + Testing Library as in `EnrichmentPanel.test.jsx`, mock `../lib/api`):
  1. `renders cover, volume name, issue number and date for each release` (date formatted by the existing `formatDate`; cover from `image.small_url` over `https`).
  2. `shows the empty state when the list is empty`.
  3. `requests the endpoint exactly once on mount` (the component only renders when signed in).
  4. `ignores a response that arrives after unmount` (abort/guard flag, no state update).
  5. `no console.error on a 502`: show an inline "Couldn't load new releases" instead.
  6. `Check Now refetches the section`.
  7. Implement; images use `height: auto` / `object-fit: cover`, with `loading="lazy"`. Run `npm --prefix client run test` and `build`.
- **Commit**: `feat(client): add New this week section to releases page`

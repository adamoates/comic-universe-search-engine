# release-alerts: "New this week"

## Problem
Users track volumes but only hear about issues releasing today or in the future. An issue that came out earlier in the week is never surfaced, and `releases:check` never tells the user about it. Add a "New this week" list and one notification per new issue.

## What the user sees
- **Releases page** (the tracker view, signed in): a "New this week" section above the Tracked / Upcoming tabs. Each entry shows the cover, volume name, issue number and release date. An empty state reads "Nothing new this week from your tracked series." Signed out: nothing new, the page already asks to sign in and fires no request.
- **Bell**: one notification per new issue, e.g. title `Batman #12`, message `New this week from "Batman"`. Re-running `releases:check` or the manual check creates no duplicates.

## Definitions
- **Release date** of an issue: Comic Vine `store_date`, or `cover_date` when `store_date` is null/empty. Issues with neither are ignored.
- **This week**: `today - 6 days <= release date <= today`, inclusive, today being `now()->toDateString()` in the app timezone (7 calendar days). Future dates are not "new this week" (the existing `upcoming` flow covers them).
- **Tracked volumes only**: `resource_type = 'volume'`. Characters and story arcs are not scanned (they list many issues and would multiply upstream calls).
- Issue source: `ComicVineService::volumeIssues()` then `issueDetail()` for the volume's last 10 issues (same bound and ordering assumption as the existing `upcomingFor()`). An upstream failure for one volume or issue is logged and skipped. Comic Vine only; no new keys, env vars or accounts.

## API contract
| Method | Path | Auth | Request | Response | Errors |
|---|---|---|---|---|---|
| GET | `/api/releases/new-this-week` | `auth:sanctum` | none | 200 `{"releases": [Release]}`, newest date first, ties by `id` desc; `[]` when the user tracks no volume | 401 `{"error":"Unauthenticated"}` for guests (also without `Accept: application/json`) |

`Release` (camelCase, like `/api/releases/upcoming`):
`{id: int, name: string|null, issueNumber: string|null, storeDate: string|null, coverDate: string|null, releaseDate: "YYYY-MM-DD", image: object|null, volume: {id, name}|null, volumeName: string|null, trackedItemId: int}`
`name` is the issue name, falling back to the volume name. `volumeName` is `volume.name`, falling back to the tracked item's name.

The response is scoped to the user's own tracked items. It is cached per user for 15 minutes under `releases:new-this-week:{user_id}`; track, untrack and `POST /api/releases/check` forget it. Comic Vine failures for a volume drop that volume; they do not fail the request.

No other endpoint changes. `POST /api/releases/check` already returns `{checked, newReleases, releases}` from `checkForUser()`; the new notifications are included in `releases` and `newReleases`.

## Notifications
`ComicNotification` of type `new_this_week`: `resource_type = 'issue'`, `comic_vine_id` = issue id, `release_date` = release date, `image` = issue image, `title` = `"{name} #{issueNumber}"` (`?` when no number, as the existing flow), `message` = `New this week from "{tracked item name}"`.
Uniqueness: one row per `(user_id, type, resource_type, comic_vine_id)`, enforced by a unique index and checked in code. Types are independent rows, but `checkForUser` skips `new_this_week` for an issue the user already has any notification for (`released_today`, `upcoming` or `new_this_week`), so a user is never told twice about the same issue. Test this, including two consecutive runs.

## Data model
Migration (own ticket, kind `data`):
- `comic_notifications.type` changes from enum(`released_today`,`upcoming`) to a string(32), so new types need no further migration (prod is pgsql, tests sqlite; use `->change()`).
- Unique index `comic_notifications_dedupe_unique` on `(user_id, type, resource_type, comic_vine_id)`. The existing code already prevents duplicates of that key, so the index is safe; the migration first deletes older duplicate rows if any exist.
- `ComicNotificationFactory` / model casts unchanged.

## Scheduling
`releases:check` (daily 08:00, `withoutOverlapping`) keeps its signature. `checkForUser()` runs the existing upcoming/today pass, then the new-this-week pass over the user's volumes. The command prints `Created N notification(s).` with N covering both.

## Out of scope / needs a human
- Nothing needs a new account, key or paid service.
- Not planned: characters and story arcs, push/email delivery, configurable window length, a per-user "mark as seen" for the section, backfilling issues older than the last 10 per volume (a volume with more than 10 releases in a week is truncated; known limitation).
- Open question for the owner: should the weekly pass also scan beyond the last 10 issues for volumes with high release frequency? Planned as no, to keep Comic Vine calls bounded.

# Automated feature pipeline

New web features are planned and built by Hermes agents, with `pm.py` (in
`~/hermes/comic-pm` on the MacBook Pro) as the project manager. One command
takes a feature from a one-line request to merged code on `develop`:

```bash
cd ~/hermes/comic-pm
python3 pm.py feature new release-alerts "Notify users about issues released this week in series they track"
python3 pm.py run release-alerts          # plan, build, review, gate, merge; stops only when it needs a human
python3 pm.py status release-alerts
```

## What happens

1. **Plan.** `feature new` creates a planning card for the architect (Claude
   Sonnet). It writes `docs/features/<slug>/spec.md`, `tickets.md` and
   `manifest.json` on branch `plan/<slug>`, validates the manifest and hands
   off. `run` checks the manifest, merges the plan into `develop` and creates
   one blocked card per ticket.
2. **Build.** A ticket is released when every ticket it depends on is merged.
   Its profile comes from its kind (table below). The worker builds it
   test-first in its own worktree on `hermes/<slug>-<id>`.
3. **Review.** Every ticket is reviewed against
   [docs/review-checklist.md](../review-checklist.md) by Claude Sonnet, or by
   the local reviewer when Sonnet wrote the ticket, so no profile reviews its
   own work.
4. **Gate.** `pm.py` copies the branch out of the Hermes container as a git
   bundle and merges it into `develop` in its own checkout. Agent-written code
   then runs only in containers that see an exported copy of the tree and no
   credentials: `composer install`, `php artisan test` and `pint --test` on
   changed PHP files, the client tests and build if `client/` changed, then a
   **live stack**: a throwaway Docker Compose project (`comic-gate`, port 8091)
   built from the merged code with `.env.example` and a fresh app key,
   migrated, and checked with real HTTP requests: the core checks in
   [tests/smoke/checks.json](../../tests/smoke/checks.json), a two-user
   sign-in and isolation flow, and the feature's own `smoke` checks. Only then
   is `develop` pushed. Any error resets `develop` to `origin/develop`.
   A ticket that changes the stack definition, CI, the smoke checks, the
   review checklist or `scripts/` waits for `pm.py approve <slug> <ticket>`,
   which shows you the diff, because the gate would otherwise run those
   changes unchecked.
5. **Recover.** A finished Hermes card cannot be reopened, so a failed gate
   creates a new fix card on the same branch with the failure output; the
   worker merges `develop` in first. The second failure goes to the architect.
   The third parks the ticket for you with a macOS notification. A running
   ticket with no new commit or file change for 30 minutes (60 for the
   architect) is reassigned to the architect. A worker that blocks itself is
   escalated once, then parked.
6. **Finish.** When every ticket is merged, `run` runs the full live check
   once more, writes `docs/features/<slug>/report.md` (who built what, how long,
   gate failures, reassignments) and notifies you.

Merging to `master`, tagging a release and anything that needs an account or a
key stay with you.

## Routing

| kind | profile | model |
|---|---|---|
| `backend` | engineer | Qwen4 (local) |
| `data` | data-engineer | Qwen4 (local) |
| `frontend` | frontend-engineer | Qwen4 (local) |
| `infra` | architect | Claude Sonnet |
| `fullstack` | architect | Claude Sonnet |

Any ticket with `"size": "l"` goes to the architect. A ticket may name an
`"assignee"` to override the table. The rules live in
[scripts/feature_manifest.py](../../scripts/feature_manifest.py).

## Writing a plan (for the planner)

Read the request, [the Laravel migration spec](../superpowers/specs/2026-12-22-laravel-api-migration.md)
(API contract and error shape), `routes/api.php`, and the code the feature
touches. Then write three files in `docs/features/<slug>/`:

**`spec.md`**: the problem, the behavior a user sees, the API contract table
for every new or changed endpoint (method, path, auth, request, response,
errors), data model changes, and what is out of scope.

**`tickets.md`**: one `## Ticket <ID>: <title>` section per ticket with:

- **Files**: exact paths to create or modify, tests included.
- **Interfaces**: what it consumes from earlier tickets and produces for later
  ones, with exact names and signatures.
- **Steps**: test-first, each step one checkable action; tests named with
  their assertions and the spec's exact values.
- **Commit**: the `type(scope): description` message.

Keep tickets small: one area each (one controller, one service, one
component), finishable in under an hour. Put migrations in their own ticket of
kind `data`. Anything that touches Docker, nginx, CI or several layers at once
is `infra` or `fullstack`.

**`manifest.json`**:

```json
{
  "slug": "release-alerts",
  "title": "New-this-week release alerts",
  "spec": "docs/features/release-alerts/spec.md",
  "plan": "docs/features/release-alerts/tickets.md",
  "tickets": {
    "F1": {"title": "Notify on issues released since the last check", "kind": "backend", "size": "m", "deps": []},
    "F2": {"title": "Show new releases in the tracker", "kind": "frontend", "size": "s", "deps": ["F1"], "frontend": true}
  },
  "smoke": [
    {"name": "tracked list needs auth", "method": "GET", "path": "/api/releases/tracked", "status": 401, "ticket": "F1"},
    {"name": "new releases list", "method": "GET", "path": "/api/releases/new", "status": 200, "auth": true, "json_keys": ["releases"], "ticket": "F1"}
  ]
}
```

Smoke check fields: `name`, `method` (default GET), `path`, `status` (a code or
a list), `ticket` (the ticket that makes the check pass: a ticket's gate runs
only the checks of tickets already merged plus its own; the final check runs
them all), and optionally `auth` (run signed in as a fresh user), `body` (JSON
for POST/PUT), `contains` (text in the response), `json` (exact top-level
values), `json_keys` (keys that must exist), `external` (calls a third-party
API; skipped unless `SMOKE_EXTERNAL=1`).

`"frontend": true` makes the worker install and run the client tests and
build. Validate before handing off:

```bash
python3 scripts/feature_manifest.py validate docs/features/<slug>/manifest.json
```

# Review checklist

Every ticket review goes through this list, in order. Each item comes from a
bug that got past tests in an earlier build. Approve only when every item that
applies holds; otherwise request changes with numbered, concrete fixes that
name the file and line.

Run first, in the ticket's worktree:

```bash
git diff develop...HEAD
php artisan test
./vendor/bin/pint --test $(git diff --name-only develop...HEAD -- '*.php')
npm --prefix client run test && npm --prefix client run build   # if client/ changed
```

## 1. Scope

- [ ] The diff touches only the ticket's Files list, or the summary says why not.
- [ ] Every behavior the ticket lists has a test that would fail without the change.

## 2. Secrets and logs

- [ ] No API key, token or password appears in code, tests, fixtures, docs or `.env.example` values (placeholders like `your_key_here` are fine; `***` is a redaction artifact, not a value).
- [ ] Exceptions that wrap HTTP client errors use `UpstreamApiException::fromTransportFailure()`, so URLs with keys never reach logs.

## 3. Input handling

- [ ] Every request field and route parameter is validated: type, length, allowed values. An array where a string is expected, a non-numeric id, or an overlong value gets 422 `{error, errors}`, never 500.
- [ ] Route parameters that are ids use `->whereNumber()`.

## 4. Authorization

- [ ] Every query for user-owned rows is scoped to `$request->user()`. Another user's id returns 404 with the ticket's message, and a test proves the row survives.
- [ ] Guests get 401 `{"error":"Unauthenticated"}` on protected routes, including requests without `Accept: application/json`.

## 5. Caching and state

- [ ] Every write that changes data behind a cache key forgets that key (track/untrack, mark read, manual checks).
- [ ] Cache keys that include user input hash it; per-user caches include the user id.
- [ ] Repeated runs do not duplicate rows (notifications, imports): there is a uniqueness check or index and a test that runs twice.

## 6. Errors and contract

- [ ] Responses match the spec's contract table exactly: status codes, field names and casing, error messages.
- [ ] Upstream failures map to 502/503/429 `{error}` through the exception handler, not ad-hoc JSON.

## 7. Frontend

- [ ] No request fires that is known to fail in the current state (for example auth-only calls while signed out), and no `console.error` for expected cases.
- [ ] Responses for a previous selection or page are ignored (abort or guard on change).
- [ ] Images keep their aspect ratio (`height: auto` or `object-fit`), use https, and use a size that fills the slot at 2x.
- [ ] External links use `rel="noopener noreferrer"`.

## 8. Running stack

- [ ] Nothing depends on the developer's local `.env` (drivers, URLs); the Docker stack sets what it needs.
- [ ] New env vars are in `.env.example` with a placeholder and a comment, and in the compose file if the stack needs them.
- [ ] New endpoints have a smoke check in the feature manifest.

## Git

- [ ] Commits follow `type(scope): description`; migrations are in their own commit; `$fillable` is explicit on new or changed models.

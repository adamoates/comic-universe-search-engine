# API Reference

Base URL: `http://localhost:4000`

All endpoints return JSON. Authenticated endpoints require a `Bearer` token in the `Authorization` header.

---

## Authentication

### POST /api/auth/register

Create a new user account.

**Auth:** None

**Request body:**

```json
{
  "email": "user@example.com",
  "password": "securepassword",
  "displayName": "Comic Fan"
}
```

All fields are required.

**Response (201):**

```json
{
  "token": "eyJhbGciOiJIUzI1NiIs...",
  "user": {
    "id": "clx1234...",
    "email": "user@example.com",
    "displayName": "Comic Fan"
  }
}
```

**Errors:**

| Status | Body | Cause |
|--------|------|-------|
| 400 | `{ "error": "Email, password, and display name are required" }` | Missing fields |
| 400 | `{ "error": "Email already registered" }` | Duplicate email |

```bash
curl -X POST http://localhost:4000/api/auth/register \
  -H "Content-Type: application/json" \
  -d '{"email":"user@example.com","password":"secret123","displayName":"Comic Fan"}'
```

---

### POST /api/auth/login

Log in with existing credentials.

**Auth:** None

**Request body:**

```json
{
  "email": "user@example.com",
  "password": "securepassword"
}
```

Both fields are required.

**Response (200):**

```json
{
  "token": "eyJhbGciOiJIUzI1NiIs...",
  "user": {
    "id": "clx1234...",
    "email": "user@example.com",
    "displayName": "Comic Fan"
  }
}
```

**Errors:**

| Status | Body | Cause |
|--------|------|-------|
| 400 | `{ "error": "Email and password are required" }` | Missing fields |
| 401 | `{ "error": "Invalid credentials" }` | Wrong email or password |

```bash
curl -X POST http://localhost:4000/api/auth/login \
  -H "Content-Type: application/json" \
  -d '{"email":"user@example.com","password":"secret123"}'
```

---

### GET /api/auth/me

Get the current user's profile.

**Auth:** Required

**Response (200):**

```json
{
  "user": {
    "id": "clx1234...",
    "email": "user@example.com",
    "displayName": "Comic Fan",
    "createdAt": "2025-01-15T10:30:00.000Z",
    "updatedAt": "2025-01-15T10:30:00.000Z"
  }
}
```

```bash
curl http://localhost:4000/api/auth/me \
  -H "Authorization: Bearer YOUR_TOKEN"
```

---

## Scanner

### GET /api/scanner/this-week

Get scored issues for this Wednesday's new releases.

**Auth:** Optional (adds `watchlistMatch` field when authenticated)

**Query parameters:**

| Param | Type | Description |
|-------|------|-------------|
| `minScore` | number | Only return issues scoring at or above this value |
| `publisher` | string | Filter by publisher name |
| `signal` | string | Filter by signal type: `firstAppearance`, `issueOne`, `keyCreator`, `movieSpec`, `death`, `storyArc` |

**Response (200):**

```json
{
  "storeDate": "2025-01-15",
  "scanStatus": "COMPLETED",
  "issues": [
    {
      "id": "clx5678...",
      "comicVineId": 12345,
      "name": "Amazing Spider-Man #42",
      "issueNumber": "42",
      "volumeName": "Amazing Spider-Man",
      "volumeId": 6789,
      "publisher": "Marvel",
      "storeDate": "2025-01-15T00:00:00.000Z",
      "coverDate": "2025-03-01",
      "imageUrl": "https://comicvine.gamespot.com/...",
      "thumbnailUrl": "https://comicvine.gamespot.com/...",
      "deck": "The debut of a new villain!",
      "totalScore": 70,
      "scoreBreakdown": {
        "firstAppearance": 50,
        "keyCreator": 20
      },
      "hasFirstAppearance": true,
      "hasKeyCreator": true,
      "hasMovieSpec": false,
      "hasDeathIssue": false,
      "hasStoryArc": false,
      "isIssueOne": false,
      "firstAppearanceDetails": [
        { "name": "Shadow Viper", "type": "character" }
      ],
      "keyCreatorDetails": [
        { "name": "Peach Momoko", "role": "cover", "tier": 1 }
      ],
      "movieSpecDetails": null,
      "deathDetails": null,
      "storyArcDetails": null,
      "watchlistMatch": true
    }
  ],
  "total": 1
}
```

```bash
curl "http://localhost:4000/api/scanner/this-week?minScore=25&signal=firstAppearance"
```

---

### GET /api/scanner/week/:date

Get scored issues for a specific week.

**Auth:** Optional

**Path parameters:**

| Param | Type | Description |
|-------|------|-------------|
| `date` | string | Date in `YYYY-MM-DD` format |

**Query parameters:** Same as `/api/scanner/this-week`.

**Response:** Same shape as `/api/scanner/this-week`.

**Errors:**

| Status | Body | Cause |
|--------|------|-------|
| 400 | `{ "error": "Invalid date format. Use YYYY-MM-DD" }` | Bad date string |

```bash
curl "http://localhost:4000/api/scanner/week/2025-01-15?publisher=Marvel"
```

---

### POST /api/scanner/run

Trigger a manual weekly scan for the current week.

**Auth:** Required

**Response (200):**

```json
{
  "totalIssues": 150,
  "flaggedCount": 12,
  "topIssues": [
    {
      "name": "Amazing Spider-Man #42",
      "totalScore": 70,
      "signals": ["firstAppearance", "keyCreator"]
    }
  ]
}
```

```bash
curl -X POST http://localhost:4000/api/scanner/run \
  -H "Authorization: Bearer YOUR_TOKEN"
```

---

### GET /api/scanner/issue/:comicVineId

Get full scored detail for a specific issue, including price data.

**Auth:** Optional (adds `watchlistMatch` field when authenticated)

**Path parameters:**

| Param | Type | Description |
|-------|------|-------------|
| `comicVineId` | number | Comic Vine issue ID |

**Response (200):**

```json
{
  "issue": {
    "comicVineId": 12345,
    "name": "Amazing Spider-Man #42",
    "totalScore": 70,
    "scoreBreakdown": { "firstAppearance": 50, "keyCreator": 20 },
    "priceData": {
      "average": 12.50,
      "median": 10.00,
      "low": 5.99,
      "high": 25.00,
      "sampleSize": 15,
      "fetchedAt": "2025-01-15T14:00:00.000Z",
      "source": "ebay"
    }
  },
  "watchlistMatch": false
}
```

**Errors:**

| Status | Body | Cause |
|--------|------|-------|
| 404 | `{ "error": "Issue not found" }` | No scored issue with this ID |

```bash
curl http://localhost:4000/api/scanner/issue/12345
```

---

## Watchlist

All watchlist endpoints require authentication.

### GET /api/watchlist

List the current user's watchlist entries.

**Auth:** Required

**Query parameters:**

| Param | Type | Description |
|-------|------|-------------|
| `all` | string | Set to `"true"` to include inactive entries |

**Response (200):**

```json
{
  "entries": [
    {
      "id": "clx9999...",
      "entityType": "character",
      "name": "Mister Fantastic",
      "comicVineId": 1234,
      "production": "Fantastic Four (2025)",
      "productionType": "movie",
      "confidence": "confirmed",
      "notes": "MCU reboot casting announced",
      "sourceUrl": "https://example.com/news",
      "active": true,
      "createdAt": "2025-01-10T08:00:00.000Z",
      "updatedAt": "2025-01-10T08:00:00.000Z"
    }
  ]
}
```

```bash
curl http://localhost:4000/api/watchlist \
  -H "Authorization: Bearer YOUR_TOKEN"
```

---

### POST /api/watchlist

Add a watchlist entry.

**Auth:** Required

**Request body:**

```json
{
  "entityType": "character",
  "name": "Mister Fantastic",
  "comicVineId": 1234,
  "production": "Fantastic Four (2025)",
  "productionType": "movie",
  "confidence": "confirmed",
  "notes": "MCU reboot",
  "sourceUrl": "https://example.com/news"
}
```

| Field | Type | Required | Description |
|-------|------|----------|-------------|
| `entityType` | string | Yes | `character`, `team`, or `property` |
| `name` | string | Yes | Entity name |
| `comicVineId` | number | No | Comic Vine entity ID |
| `production` | string | No | Movie/show name |
| `productionType` | string | No | `movie`, `tv`, `animation`, etc. |
| `confidence` | string | No | `confirmed`, `rumored`, or `speculation` (default: `rumored`) |
| `notes` | string | No | Free-text notes |
| `sourceUrl` | string | No | Link to source |

**Response (201):**

```json
{
  "entry": { ... }
}
```

**Errors:**

| Status | Body | Cause |
|--------|------|-------|
| 400 | `{ "error": "entityType and name are required" }` | Missing required fields |
| 400 | `{ "error": "entityType must be character, team, or property" }` | Invalid entity type |

```bash
curl -X POST http://localhost:4000/api/watchlist \
  -H "Authorization: Bearer YOUR_TOKEN" \
  -H "Content-Type: application/json" \
  -d '{"entityType":"character","name":"Mister Fantastic","production":"Fantastic Four (2025)","confidence":"confirmed"}'
```

---

### PUT /api/watchlist/:id

Update a watchlist entry.

**Auth:** Required

**Request body:** Any subset of the fields from POST (plus `active` as a boolean).

**Response (200):**

```json
{
  "entry": { ... }
}
```

**Errors:**

| Status | Body | Cause |
|--------|------|-------|
| 404 | `{ "error": "Watchlist entry not found" }` | Wrong ID or not yours |

```bash
curl -X PUT http://localhost:4000/api/watchlist/clx9999 \
  -H "Authorization: Bearer YOUR_TOKEN" \
  -H "Content-Type: application/json" \
  -d '{"confidence":"confirmed","active":true}'
```

---

### DELETE /api/watchlist/:id

Delete a watchlist entry.

**Auth:** Required

**Response (200):**

```json
{
  "success": true
}
```

```bash
curl -X DELETE http://localhost:4000/api/watchlist/clx9999 \
  -H "Authorization: Bearer YOUR_TOKEN"
```

---

### GET /api/watchlist/hits

Find recent scored issues that match the current user's watchlist.

**Auth:** Required

**Response (200):**

```json
{
  "hits": [
    {
      "issue": {
        "comicVineId": 12345,
        "name": "Fantastic Four #1",
        "totalScore": 65,
        "scoreBreakdown": { "movieSpeculation": 25, "issueOne": 15, "firstAppearance": 25 }
      },
      "matchedWatchlistEntries": [
        {
          "name": "Mister Fantastic",
          "production": "Fantastic Four (2025)",
          "confidence": "confirmed"
        }
      ]
    }
  ],
  "total": 1
}
```

```bash
curl http://localhost:4000/api/watchlist/hits \
  -H "Authorization: Bearer YOUR_TOKEN"
```

---

## Releases

All release tracking endpoints require authentication.

### GET /api/releases/tracked

List all items the user is tracking.

**Auth:** Required

**Response (200):**

```json
{
  "tracked": [
    {
      "id": "clxabc...",
      "comicVineId": 5678,
      "resourceType": "volume",
      "name": "Amazing Spider-Man",
      "imageUrl": "https://comicvine.gamespot.com/...",
      "publisher": "Marvel",
      "trackedAt": "2025-01-10T08:00:00.000Z",
      "lastChecked": "2025-01-15T14:00:00.000Z",
      "latestKnownIssueId": 99999
    }
  ]
}
```

```bash
curl http://localhost:4000/api/releases/tracked \
  -H "Authorization: Bearer YOUR_TOKEN"
```

---

### POST /api/releases/track

Track a volume, character, or story arc for new releases.

**Auth:** Required

**Request body:**

```json
{
  "comicVineId": 5678,
  "resourceType": "volume",
  "name": "Amazing Spider-Man",
  "imageUrl": "https://comicvine.gamespot.com/...",
  "publisher": "Marvel"
}
```

| Field | Type | Required | Description |
|-------|------|----------|-------------|
| `comicVineId` | number | Yes | Comic Vine entity ID |
| `resourceType` | string | Yes | `volume`, `character`, or `story_arc` |
| `name` | string | Yes | Display name |
| `imageUrl` | string | No | Cover/thumbnail URL |
| `publisher` | string | No | Publisher name |

**Response (201):** The created tracked item.

**Errors:**

| Status | Body | Cause |
|--------|------|-------|
| 400 | `{ "error": "comicVineId, resourceType, and name are required" }` | Missing fields |
| 400 | `{ "error": "resourceType must be volume, character, or story_arc" }` | Invalid type |

```bash
curl -X POST http://localhost:4000/api/releases/track \
  -H "Authorization: Bearer YOUR_TOKEN" \
  -H "Content-Type: application/json" \
  -d '{"comicVineId":5678,"resourceType":"volume","name":"Amazing Spider-Man"}'
```

---

### DELETE /api/releases/track/:id

Remove a tracked item.

**Auth:** Required

**Response (200):**

```json
{
  "success": true
}
```

```bash
curl -X DELETE http://localhost:4000/api/releases/track/clxabc \
  -H "Authorization: Bearer YOUR_TOKEN"
```

---

### GET /api/releases/upcoming

Get upcoming releases for all tracked items.

**Auth:** Required

**Response (200):**

```json
{
  "releases": [
    {
      "trackedItem": {
        "name": "Amazing Spider-Man",
        "resourceType": "volume"
      },
      "issues": [
        {
          "id": 100000,
          "name": "Amazing Spider-Man #43",
          "issueNumber": "43",
          "storeDate": "2025-01-22",
          "imageUrl": "https://comicvine.gamespot.com/..."
        }
      ]
    }
  ]
}
```

```bash
curl http://localhost:4000/api/releases/upcoming \
  -H "Authorization: Bearer YOUR_TOKEN"
```

---

### POST /api/releases/check

Manually check for new releases across all tracked items.

**Auth:** Required

**Response (200):**

```json
{
  "checked": 5,
  "newReleases": 2,
  "releases": [ ... ]
}
```

```bash
curl -X POST http://localhost:4000/api/releases/check \
  -H "Authorization: Bearer YOUR_TOKEN"
```

---

### GET /api/releases/notifications

Get the user's notifications (most recent 100).

**Auth:** Required

**Response (200):**

```json
{
  "notifications": [
    {
      "id": "clxnotif...",
      "type": "new_release",
      "title": "New Issue: Amazing Spider-Man #43",
      "message": "A new issue of Amazing Spider-Man is out this week.",
      "scoredIssueId": "clx5678...",
      "imageUrl": "https://comicvine.gamespot.com/...",
      "read": false,
      "createdAt": "2025-01-15T14:00:00.000Z"
    }
  ],
  "unread": 3
}
```

```bash
curl http://localhost:4000/api/releases/notifications \
  -H "Authorization: Bearer YOUR_TOKEN"
```

---

### PUT /api/releases/notifications/:id/read

Mark a single notification as read.

**Auth:** Required

**Response (200):**

```json
{
  "success": true
}
```

```bash
curl -X PUT http://localhost:4000/api/releases/notifications/clxnotif/read \
  -H "Authorization: Bearer YOUR_TOKEN"
```

---

### PUT /api/releases/notifications/read-all

Mark all of the user's notifications as read.

**Auth:** Required

**Response (200):**

```json
{
  "success": true
}
```

```bash
curl -X PUT http://localhost:4000/api/releases/notifications/read-all \
  -H "Authorization: Bearer YOUR_TOKEN"
```

---

## Prices

### GET /api/prices/:comicVineId

Get cached price data for an issue. Automatically refreshes if data is older than 24 hours.

**Auth:** None

**Path parameters:**

| Param | Type | Description |
|-------|------|-------------|
| `comicVineId` | number | Comic Vine issue ID |

**Response (200):**

```json
{
  "prices": {
    "average": 12.50,
    "median": 10.00,
    "low": 5.99,
    "high": 25.00,
    "sampleSize": 15,
    "listings": [
      { "title": "Amazing Spider-Man #42 NM", "price": 12.99 }
    ],
    "fetchedAt": "2025-01-15T14:00:00.000Z",
    "source": "ebay"
  }
}
```

Returns `{ "prices": null }` if eBay integration is not configured or no listings were found.

If the cached data is stale, the response includes `"stale": true` and a background refresh is triggered.

```bash
curl http://localhost:4000/api/prices/12345
```

---

### POST /api/prices/:comicVineId/refresh

Force-refresh price data from eBay, ignoring the cache.

**Auth:** None

**Response (200):**

```json
{
  "prices": {
    "average": 12.50,
    "median": 10.00,
    "low": 5.99,
    "high": 25.00,
    "sampleSize": 15,
    "listings": [ ... ],
    "fetchedAt": "2025-01-15T16:00:00.000Z",
    "source": "ebay"
  }
}
```

```bash
curl -X POST http://localhost:4000/api/prices/12345/refresh
```

---

## Search

### GET /api/search

Search the Comic Vine database.

**Auth:** None

**Query parameters:**

| Param | Type | Default | Description |
|-------|------|---------|-------------|
| `query` | string | — | Search query (required, max 200 characters) |
| `type` | string | `character` | Resource type: `character`, `issue`, `volume`, or `story_arc` |
| `page` | number | `1` | Page number (must be positive integer) |

**Response (200):**

```json
{
  "results": [
    {
      "id": 1234,
      "name": "Spider-Man",
      "image": { "medium_url": "https://..." },
      "deck": "Bitten by a radioactive spider..."
    }
  ],
  "total": 42,
  "page": 1,
  "limit": 20
}
```

**Errors:**

| Status | Body | Cause |
|--------|------|-------|
| 400 | `{ "error": "Query parameter is required" }` | Missing `query` |
| 400 | `{ "error": "Query too long (max 200 characters)" }` | Query exceeds limit |
| 400 | `{ "error": "Invalid type..." }` | Invalid `type` value |
| 400 | `{ "error": "Page must be a positive integer" }` | Invalid `page` |

```bash
curl "http://localhost:4000/api/search?query=spider-man&type=character&page=1"
```

---

### GET /api/characters/:id

Get detailed character info from Comic Vine.

**Auth:** None

**Path parameters:**

| Param | Type | Description |
|-------|------|-------------|
| `id` | number | Comic Vine character ID (must be positive integer) |

**Response (200):** Comic Vine character result object.

```bash
curl http://localhost:4000/api/characters/1234
```

---

### GET /api/issues/:id

Get detailed issue info from Comic Vine.

**Auth:** None

**Path parameters:**

| Param | Type | Description |
|-------|------|-------------|
| `id` | number | Comic Vine issue ID (must be positive integer) |

**Response (200):** Comic Vine issue result object.

```bash
curl http://localhost:4000/api/issues/5678
```

---

## Common Errors

| Status | Meaning |
|--------|---------|
| 400 | Bad request — invalid or missing parameters |
| 401 | Unauthorized — missing or invalid JWT token |
| 404 | Not found — resource doesn't exist or doesn't belong to you |
| 429 | Rate limited — too many requests |
| 500 | Server error |

# Architecture

## System Overview

```mermaid
graph TD
    subgraph External APIs
        CV[Comic Vine API]
        EB[eBay Browse API]
    end

    subgraph Cron
        CR[node-cron<br/>Wed 2PM UTC]
    end

    subgraph Express API
        RT[Routes]
        AU[Auth Middleware]
        SC[Scanner Service]
        SE[Scoring Engine]
        RC[Release Checker]
        PR[Pricing Aggregator]
        EB_CLIENT[eBay Client]
    end

    subgraph Database
        PG[(PostgreSQL)]
        PS[Prisma ORM]
    end

    subgraph React Frontend
        APP[App Router]
        DASH[Investment Dashboard]
        DET[Issue Detail]
        WL[Watchlist Manager]
        REL[Release Tracker]
        AUTH_UI[Login / Register]
    end

    APP -->|REST + JWT| RT
    RT --> AU
    AU --> RT
    CR -->|runWeeklyScan| SC
    SC -->|fetchIssues| CV
    SC -->|scoreIssue| SE
    SE -->|lookupCreators| PS
    SE -->|matchWatchlist| PS
    SC -->|store results| PS
    RC -->|checkReleases| CV
    RC -->|createNotifications| PS
    PR --> EB_CLIENT
    EB_CLIENT -->|search listings| EB
    PR -->|cache prices| PS
    RT --> SC
    RT --> RC
    RT --> PR
    PS --> PG
```

## Data Flow

### Weekly Scan

```mermaid
sequenceDiagram
    participant Cron
    participant Scanner
    participant ComicVine as Comic Vine API
    participant Scoring as Scoring Engine
    participant DB as PostgreSQL

    Cron->>Scanner: runWeeklyScan(wednesday)
    Scanner->>DB: Create WeeklyScan (RUNNING)
    Scanner->>ComicVine: Fetch issues by store_date
    ComicVine-->>Scanner: Issue list
    loop Each issue
        Scanner->>ComicVine: Fetch issue detail
        ComicVine-->>Scanner: Characters, credits, arcs
        Scanner->>Scoring: scoreIssue(issueData)
        Scoring->>DB: Lookup HotCreators
        Scoring->>DB: Lookup WatchlistEntries
        Scoring-->>Scanner: { totalScore, breakdown, signals }
        Scanner->>DB: Upsert ScoredIssue
    end
    Scanner->>DB: Update WeeklyScan (COMPLETED)
    Scanner->>DB: Create Notifications for matched users
```

### Authentication Flow

```mermaid
sequenceDiagram
    participant Client
    participant API
    participant DB

    Client->>API: POST /api/auth/register { email, password, displayName }
    API->>DB: Hash password, create User
    DB-->>API: User record
    API->>API: Sign JWT { userId }
    API-->>Client: { token, user }

    Note over Client: Store token in localStorage

    Client->>API: GET /api/scanner/this-week (Authorization: Bearer token)
    API->>API: Verify JWT, extract userId
    API->>DB: Fetch scored issues + watchlist matches
    DB-->>API: Results
    API-->>Client: { issues, watchlistMatch flags }
```

### Pricing Flow

```mermaid
sequenceDiagram
    participant Client
    participant API
    participant Aggregator
    participant eBay as eBay Browse API
    participant DB

    Client->>API: GET /api/prices/:comicVineId
    API->>DB: Check PriceData cache
    alt Cache fresh (< 24h)
        DB-->>API: Cached prices
        API-->>Client: { prices }
    else Cache stale or missing
        API->>Aggregator: getPriceData(issue)
        Aggregator->>eBay: Search sold listings
        eBay-->>Aggregator: Listing results
        Aggregator->>Aggregator: Compute avg, median, low, high
        Aggregator->>DB: Store PriceData
        Aggregator-->>API: Price stats
        API-->>Client: { prices }
    end
```

## Database Schema

### Models

| Model | Purpose | Key relationships |
|-------|---------|-------------------|
| **User** | Registered user account | Has many TrackedItems, WatchlistEntries, Notifications; has one ScanPreference |
| **ScanPreference** | Per-user scan notification settings | Belongs to User (1:1) |
| **WeeklyScan** | Record of a weekly scan run | Has many ScoredIssues |
| **ScoredIssue** | A comic issue with its investment score | Belongs to WeeklyScan; has optional PriceData |
| **TrackedItem** | A volume/character/arc the user follows for new releases | Belongs to User |
| **WatchlistEntry** | A character/team/property tied to a movie/show | Belongs to User |
| **PriceData** | Cached eBay pricing for an issue | Belongs to ScoredIssue (1:1) |
| **Notification** | Alert about a new release or matched issue | Belongs to User |
| **HotCreator** | An artist/writer whose work adds value | Standalone, referenced by scoring engine |

### Entity Relationship Diagram

```mermaid
erDiagram
    User ||--o| ScanPreference : has
    User ||--o{ TrackedItem : tracks
    User ||--o{ WatchlistEntry : watches
    User ||--o{ Notification : receives
    WeeklyScan ||--o{ ScoredIssue : contains
    ScoredIssue ||--o| PriceData : has

    User {
        string id PK
        string email UK
        string passwordHash
        string displayName
    }

    ScoredIssue {
        string id PK
        int comicVineId UK
        string name
        int totalScore
        json scoreBreakdown
        boolean hasFirstAppearance
        boolean hasKeyCreator
        boolean hasMovieSpec
        boolean hasDeathIssue
        boolean hasStoryArc
        boolean isIssueOne
    }

    HotCreator {
        string id PK
        string name UK
        int comicVineId UK
        int tier
        boolean active
    }

    WatchlistEntry {
        string id PK
        string entityType
        string name
        string confidence
        boolean active
    }
```

### Key Indexes

- `ScoredIssue.storeDate` — fast weekly lookups
- `ScoredIssue.totalScore` — sorting by score
- `ScoredIssue.hasFirstAppearance` — signal filtering
- `Notification(userId, read)` — unread count
- `Notification(userId, createdAt)` — recent notifications

## Cron Job

Defined in `api/app.js`:

```
Schedule: 0 14 * * 3
```

This translates to **every Wednesday at 14:00 UTC** (9:00 AM Eastern), which is "New Comic Book Day" — when new comics hit store shelves.

The cron job calls `runWeeklyScan(today)`, which:

1. Creates a `WeeklyScan` record with status `RUNNING`
2. Fetches all issues from Comic Vine with that week's store date
3. Scores each issue through the scoring engine
4. Stores results as `ScoredIssue` records
5. Creates notifications for users whose tracked items or watchlist entries match
6. Updates the `WeeklyScan` to `COMPLETED` (or `FAILED` on error)

## Directory Structure

```
comic-universe-search-engine/
├── README.md                          # Project overview and setup
├── docker-compose.yml                 # PostgreSQL + API + Client services
├── docs/
│   ├── API.md                         # Full API reference
│   ├── SCORING.md                     # Scoring algorithm details
│   └── ARCHITECTURE.md                # This file
├── api/
│   ├── Dockerfile                     # API container config
│   ├── package.json                   # Express, Prisma, JWT, etc.
│   ├── .env.example                   # Environment variable template
│   ├── app.js                         # Express entry point, middleware, cron
│   ├── middleware/
│   │   └── auth.js                    # JWT authenticate & optionalAuth
│   ├── prisma/
│   │   ├── schema.prisma              # Database models and relations
│   │   └── seed.js                    # Hot creator seed data
│   ├── routes/
│   │   ├── index.js                   # Health check, search, character/issue detail
│   │   ├── auth.js                    # Register, login, profile
│   │   ├── scanner.js                 # Weekly scan results, manual scan trigger
│   │   ├── watchlist.js               # Movie/TV speculation watchlist CRUD
│   │   ├── releases.js                # Release tracking, notifications
│   │   └── prices.js                  # eBay pricing lookup and cache
│   └── services/
│       ├── auth.js                    # Password hashing, JWT sign/verify
│       ├── db.js                      # Prisma client singleton
│       ├── scanner.js                 # Weekly scan orchestration, notifications
│       ├── releaseChecker.js          # Comic Vine release fetching
│       └── scoring/
│       │   ├── config.js              # Weights, thresholds, valuable roles
│       │   └── engine.js              # scoreIssue() implementation
│       └── pricing/
│           ├── aggregator.js          # Price stats computation, caching
│           └── ebay.js                # eBay Browse API client
└── client/
    ├── Dockerfile                     # Client container config
    ├── package.json                   # React, Vite, React Router
    ├── vite.config.js                 # Dev proxy to API
    └── src/
        ├── main.jsx                   # React entry point
        ├── App.jsx                    # Router and layout
        ├── App.css                    # Global styles
        ├── context/
        │   └── AuthContext.jsx        # JWT auth state management
        ├── components/
        │   ├── InvestmentDashboard.jsx  # Main scanner results view
        │   ├── IssueDetail.jsx          # Individual issue detail + pricing
        │   ├── LoginPage.jsx            # Login form
        │   ├── RegisterPage.jsx         # Registration form
        │   ├── ReleaseTracker.jsx       # Tracked releases view
        │   ├── WatchlistManager.jsx     # Watchlist CRUD interface
        │   ├── ScoreGauge.jsx           # Visual score indicator
        │   ├── SignalBadge.jsx          # Signal type badge component
        │   └── NotificationBell.jsx     # Notification dropdown
        └── services/
            └── api.js                 # HTTP client with token management
```

## Security

- **Authentication:** JWT tokens signed with `JWT_SECRET`, bcrypt password hashing
- **HTTP security:** Helmet for security headers
- **CORS:** Configurable origin via `CORS_ORIGIN`
- **Rate limiting:** express-rate-limit on all routes
- **Input validation:** Parameter type checks and length limits on all endpoints
- **SQL injection prevention:** Prisma parameterized queries (no raw SQL)

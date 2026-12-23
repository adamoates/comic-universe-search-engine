# Comic Investment Scanner

**Automatically scan weekly comic releases and flag issues worth investing in.**

## What It Does

- **Scans every Wednesday's new releases** via the Comic Vine API and scores each issue for investment potential
- **Detects six investment signals**: first appearances, key creators, movie/TV speculation matches, death issues, story arc starts, and #1 issues
- **Tracks your watchlist** of characters tied to upcoming movies/shows and alerts you when they appear in new comics
- **Shows eBay market prices** (optional) so you can see what flagged issues are actually selling for

## Architecture

```mermaid
graph TD
    subgraph Frontend
        A[React 19 + Vite]
    end

    subgraph Backend
        B[Express 5 API]
        C[Scoring Engine]
        D[Cron Job<br/>Wed 2PM UTC]
    end

    subgraph External
        E[Comic Vine API]
        F[eBay Browse API]
    end

    G[(PostgreSQL)]

    A -->|REST + JWT| B
    D -->|Weekly scan| B
    B --> C
    B -->|Fetch issues & characters| E
    B -->|Price lookups| F
    B -->|Prisma ORM| G
    C -->|Score & flag| G
```

## Quick Start (Docker)

```bash
git clone https://github.com/adamoates/comic-universe-search-engine.git
cd comic-universe-search-engine

# Configure environment
cp api/.env.example api/.env
# Edit api/.env — at minimum set COMIC_VINE_API_KEY

docker-compose up
```

- Frontend: http://localhost:3000
- API: http://localhost:4000

The Docker setup runs PostgreSQL, the API (with auto-migration), and the React client.

## Manual Setup

### Prerequisites

- Node.js 18+
- PostgreSQL 14+

### 1. Database

Create a PostgreSQL database:

```sql
CREATE USER comic_user WITH PASSWORD 'comic_pass';
CREATE DATABASE comic_scanner OWNER comic_user;
```

### 2. API

```bash
cd api
cp .env.example .env
# Edit .env with your COMIC_VINE_API_KEY and DATABASE_URL

npm install
npx prisma migrate deploy
npx prisma db seed
npm start
```

The API starts on http://localhost:4000.

### 3. Client

```bash
cd client
npm install
npm run dev
```

The client starts on http://localhost:3000 and proxies `/api` requests to the API.

## Environment Variables

| Variable | Required | Default | Description |
|----------|----------|---------|-------------|
| `COMIC_VINE_API_KEY` | Yes | — | API key from [Comic Vine](https://comicvine.gamespot.com/api/) |
| `DATABASE_URL` | Yes | — | PostgreSQL connection string |
| `JWT_SECRET` | Yes | — | Secret for signing JWT tokens (use a long random string) |
| `PORT` | No | `4000` | API server port |
| `CORS_ORIGIN` | No | `http://localhost:3000` | Allowed CORS origin for the frontend |
| `EBAY_CLIENT_ID` | No | — | eBay developer app client ID (enables pricing) |
| `EBAY_CLIENT_SECRET` | No | — | eBay developer app client secret |

## API Endpoints

| Method | Path | Auth | Description |
|--------|------|------|-------------|
| `GET` | `/` | — | Health check |
| `GET` | `/api/search` | — | Search Comic Vine (characters, issues, volumes, story arcs) |
| `GET` | `/api/characters/:id` | — | Character detail from Comic Vine |
| `GET` | `/api/issues/:id` | — | Issue detail from Comic Vine |
| `POST` | `/api/auth/register` | — | Register a new user |
| `POST` | `/api/auth/login` | — | Log in and receive JWT |
| `GET` | `/api/auth/me` | Yes | Current user profile |
| `GET` | `/api/scanner/this-week` | Optional | This week's scored releases |
| `GET` | `/api/scanner/week/:date` | Optional | Scored releases for a specific week |
| `POST` | `/api/scanner/run` | Yes | Trigger a manual scan |
| `GET` | `/api/scanner/issue/:comicVineId` | Optional | Full scored issue detail with prices |
| `GET` | `/api/watchlist` | Yes | List watchlist entries |
| `POST` | `/api/watchlist` | Yes | Add a watchlist entry |
| `PUT` | `/api/watchlist/:id` | Yes | Update a watchlist entry |
| `DELETE` | `/api/watchlist/:id` | Yes | Delete a watchlist entry |
| `GET` | `/api/watchlist/hits` | Yes | Issues matching your watchlist |
| `GET` | `/api/releases/tracked` | Yes | List tracked items |
| `POST` | `/api/releases/track` | Yes | Track a volume, character, or story arc |
| `DELETE` | `/api/releases/track/:id` | Yes | Untrack an item |
| `GET` | `/api/releases/upcoming` | Yes | Upcoming releases for tracked items |
| `POST` | `/api/releases/check` | Yes | Manual release check |
| `GET` | `/api/releases/notifications` | Yes | Your notifications |
| `PUT` | `/api/releases/notifications/:id/read` | Yes | Mark notification read |
| `PUT` | `/api/releases/notifications/read-all` | Yes | Mark all notifications read |
| `GET` | `/api/prices/:comicVineId` | — | Price data for an issue |
| `POST` | `/api/prices/:comicVineId/refresh` | — | Force-refresh price data |

See [docs/API.md](docs/API.md) for full request/response schemas and curl examples.

## Scoring Algorithm

Each issue is scored by six signal types with configurable weights:

| Signal | Condition | Points |
|--------|-----------|--------|
| First appearance (character) | New character debuts | +50 |
| First appearance (team) | New team debuts | +40 |
| First appearance (concept) | New concept introduced | +10 |
| Issue #1 | Issue number is "1" | +15 |
| Key creator (Tier 1) | Cover variant artist like Peach Momoko | +20 |
| Key creator (Tier 2) | In-demand artists like Skottie Young | +12 |
| Key creator (Tier 3) | Legendary creators like Jim Lee | +5 |
| Movie/TV speculation (confirmed) | Character in a confirmed production | +25 |
| Movie/TV speculation (rumored) | Character in a rumored production | +15 |
| Movie/TV speculation (default) | Character in speculative match | +8 |
| Death issue | Character dies in issue | +30 |
| Story arc start | Issue begins a story arc | +10 |

**Thresholds:** HIGH >= 50 | MEDIUM >= 25 | LOW >= 10

Example: An issue with a first appearance character (+50) and a Tier 1 key creator on the cover (+20) scores **70** — flagged as **HIGH**.

See [docs/SCORING.md](docs/SCORING.md) for the full algorithm breakdown.

## Hot Creators

The scanner ships with 14 seeded "hot creators" whose cover variants and interior work are tracked:

| Tier | Creators |
|------|----------|
| **Tier 1** (+20 pts) | Peach Momoko, Stanley "Artgerm" Lau, J. Scott Campbell |
| **Tier 2** (+12 pts) | Skottie Young, Adam Hughes, Frank Cho, Jenny Frison, Joshua Middleton, Gabriele Dell'Otto |
| **Tier 3** (+5 pts) | Todd McFarlane, Jim Lee, Alex Ross, Greg Capullo, Mark Brooks |

Add more creators by editing `api/prisma/seed.js` and re-running `npx prisma db seed`.

## eBay Integration (Optional)

To enable live pricing from eBay:

1. Create a developer account at [eBay Developer Program](https://developer.ebay.com/)
2. Create an application to get your Client ID and Client Secret
3. Set `EBAY_CLIENT_ID` and `EBAY_CLIENT_SECRET` in your `.env`

The scanner will automatically look up sold listings and show average, median, low, and high prices. Price data is cached for 24 hours.

## Tech Stack

- **Frontend:** React 19, Vite 6, React Router 7
- **Backend:** Express 5, Node.js
- **Database:** PostgreSQL 16, Prisma 7
- **Auth:** JWT (jsonwebtoken + bcryptjs)
- **External APIs:** Comic Vine, eBay Browse API
- **Infrastructure:** Docker Compose, node-cron
- **Security:** Helmet, CORS, express-rate-limit

## Contributing

1. Fork the repo
2. Create a feature branch (`git checkout -b feature/my-feature`)
3. Commit your changes
4. Push to the branch
5. Open a Pull Request

## License

ISC

## Attribution

Data provided by [Comic Vine](https://comicvine.gamespot.com/). Used for non-commercial purposes only.

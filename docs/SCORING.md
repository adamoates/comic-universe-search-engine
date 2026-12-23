# Scoring Algorithm

The scoring engine evaluates each issue from the weekly Comic Vine release list and assigns an investment score based on six signal types.

## Overview

When a weekly scan runs (automatically every Wednesday at 2 PM UTC, or manually via the API), the scanner:

1. Fetches all issues with that week's store date from Comic Vine
2. For each issue, pulls detailed data including character credits, person credits, and story arcs
3. Runs the scoring engine against each issue
4. Stores scored issues in the database with their breakdown

## Signal Types

### 1. First Appearance

Detects characters, teams, or concepts debuting in an issue.

| Sub-signal | Comic Vine field | Points |
|-----------|------------------|--------|
| New character | `first_appearance_characters` | +50 per character |
| New team | `first_appearance_teams` | +40 per team |
| New concept | `first_appearance_concepts` | +10 per concept |

First appearances are the strongest investment signal — a character's debut issue almost always appreciates in value, especially if that character later appears in media.

### 2. Issue #1

Checks if the issue number is `"1"`.

| Condition | Points |
|-----------|--------|
| `issue_number === "1"` | +15 |

New series launches (#1 issues) often have collector appeal and variant covers.

### 3. Key Creator

Matches the issue's `person_credits` against the HotCreator database. Only credits in **valuable roles** are counted:

- writer
- artist
- penciler / penciller
- cover
- painter

Each matched creator adds points based on their tier:

| Tier | Points | Description |
|------|--------|-------------|
| Tier 1 | +20 | Premium cover artists whose variants command the highest premiums |
| Tier 2 | +12 | In-demand artists with strong variant and interior followings |
| Tier 3 | +5 | Legendary creators whose involvement is noteworthy |

Creators are matched by name or Comic Vine ID against the `HotCreator` table. Only active creators are considered.

### 4. Movie/TV Speculation

Matches the issue's `character_credits` against the user's watchlist entries. This detects when characters tied to upcoming movies or TV shows appear in new comics.

| Confidence level | Points |
|-----------------|--------|
| Confirmed production | +25 |
| Rumored production | +15 |
| Default/speculation | +8 |

The confidence level comes from the watchlist entry's `confidence` field, set when the user adds or updates the entry.

### 5. Death Issue

Checks if any character dies in the issue.

| Condition | Points |
|-----------|--------|
| `character_died_in` has entries | +30 per death |

Character death issues are historically significant for collectors and often see price spikes.

### 6. Story Arc

Checks if the issue is part of or starts a story arc.

| Condition | Points |
|-----------|--------|
| `story_arc_credits` has entries | +10 per arc |

Major crossover events and story arcs drive collector interest.

## Score Thresholds

After computing the total score, each issue is classified:

| Threshold | Minimum Score | Meaning |
|-----------|--------------|---------|
| **HIGH** | >= 50 | Strong investment signal — likely to appreciate |
| **MEDIUM** | >= 25 | Moderate signal — worth watching |
| **LOW** | >= 10 | Mild signal — minor collector interest |
| None | < 10 | Not flagged |

## Score Breakdown

Each scored issue stores a `scoreBreakdown` object showing which signals contributed:

```json
{
  "firstAppearance": 50,
  "keyCreator": 20,
  "movieSpeculation": 0,
  "deathIssue": 0,
  "storyArc": 0,
  "issueOne": 0
}
```

Along with detailed `signals` for each detection:

```json
{
  "firstAppearances": [
    { "name": "Shadow Viper", "type": "character" }
  ],
  "keyCreators": [
    { "name": "Peach Momoko", "role": "cover", "tier": 1 }
  ],
  "deaths": [],
  "movieSpecs": [],
  "storyArcs": []
}
```

## Examples

**Example 1 — High-value first appearance:**

An issue introduces a new character (Shadow Viper) with a Peach Momoko cover variant:
- First appearance character: +50
- Key creator Tier 1 (Peach Momoko, cover): +20
- **Total: 70 — HIGH**

**Example 2 — Speculation play:**

A new #1 issue features a character confirmed for an upcoming MCU film:
- Issue #1: +15
- Movie speculation (confirmed): +25
- **Total: 40 — MEDIUM**

**Example 3 — Death event:**

A major character dies in an issue that's part of a crossover story arc, with a Skottie Young variant cover:
- Death issue: +30
- Story arc: +10
- Key creator Tier 2 (Skottie Young, cover): +12
- **Total: 52 — HIGH**

**Example 4 — Minor signal:**

A regular issue in an ongoing series features an Alex Ross interior:
- Key creator Tier 3 (Alex Ross, painter): +5
- **Total: 5 — Not flagged**

## Weights Reference

All weights are defined in `api/services/scoring/config.js`:

```js
weights: {
  firstAppearanceCharacter: 50,
  firstAppearanceTeam: 40,
  firstAppearanceConcept: 10,
  issueOne: 15,
  keyCreatorTier1: 20,
  keyCreatorTier2: 12,
  keyCreatorTier3: 5,
  movieSpecConfirmed: 25,
  movieSpecRumored: 15,
  movieSpeculation: 8,
  deathIssue: 30,
  storyArcStart: 10,
}
```

## Customizing Weights

To adjust the scoring to your investment strategy:

1. Edit `api/services/scoring/config.js`
2. Modify the `weights` object values
3. Optionally adjust `thresholds` for HIGH/MEDIUM/LOW classification
4. Restart the API server

For example, if you value movie speculation more heavily:

```js
movieSpecConfirmed: 40,  // was 25
movieSpecRumored: 25,    // was 15
```

## Hot Creators

The HotCreator table tracks artists and writers whose involvement adds investment value. The system ships with 14 seeded creators:

### Tier 1 — Premium Cover Artists (+20 pts)

| Creator | Notes |
|---------|-------|
| Peach Momoko | Momoko variants are among the most sought-after in modern comics |
| Stanley "Artgerm" Lau | Artgerm covers consistently command premium prices |
| J. Scott Campbell | Long-running variant cover artist with dedicated collector following |

### Tier 2 — In-Demand Artists (+12 pts)

| Creator | Notes |
|---------|-------|
| Skottie Young | Known for "baby variant" covers with strong collector appeal |
| Adam Hughes | Iconic cover artist, especially for female characters |
| Frank Cho | Known for detailed figure work and variant covers |
| Jenny Frison | Rising cover artist with growing collector demand |
| Joshua Middleton | Premium variant cover artist |
| Gabriele Dell'Otto | Painted cover specialist with European art influence |

### Tier 3 — Legendary Creators (+5 pts)

| Creator | Notes |
|---------|-------|
| Todd McFarlane | Spider-Man and Spawn creator, iconic art style |
| Jim Lee | X-Men legend, DC publisher, still doing occasional covers |
| Alex Ross | Painted realism master, Kingdom Come artist |
| Greg Capullo | Batman artist, known for cover work |
| Mark Brooks | Interconnecting cover specialist |

### Adding More Creators

Edit `api/prisma/seed.js` and add entries to the `hotCreators` array:

```js
{
  name: "New Artist Name",
  comicVineId: 12345,  // optional, helps matching
  tier: 2,
  notes: "Why this creator matters",
  active: true,
}
```

Then run:

```bash
npx prisma db seed
```

The seed uses `upsert` on the creator name, so existing entries are updated and new ones are added.

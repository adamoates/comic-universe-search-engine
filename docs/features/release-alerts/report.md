# Build report: New-this-week release alerts

Planned and built by the Hermes pipeline (pm.py). Started 2026-12-23T00:57:15Z, finished 2026-12-23T03:56:51Z.
Final live check: passed.

| Ticket | Kind | Size | Cards | Gate failures | Escalated | Result |
|---|---|---|---|---|---|---|
| F1 Notification type string and dedupe index | data | s | 1 | 0 | no | merged |
| F2 New-this-week query in ReleaseCheckerService | backend | m | 1 | 0 | no | merged |
| F3 Create new_this_week notifications in the check | backend | m | 1 | 0 | no | merged |
| F4 GET /api/releases/new-this-week | backend | s | 1 | 0 | no | merged |
| F5 New this week section in the releases page | frontend | s | 1 | 0 | no | merged |

## Events

- 2026-12-23T00:59:14Z plan: plan merged into develop (25807f5ac5)
- 2026-12-23T00:59:17Z F1: card t_db3f2307 for data-engineer
- 2026-12-23T00:59:20Z F2: card t_88386464 for engineer
- 2026-12-23T00:59:23Z F3: card t_0e3e95d0 for engineer
- 2026-12-23T00:59:26Z F4: card t_96eddf50 for engineer
- 2026-12-23T00:59:29Z F5: card t_e3700e81 for frontend-engineer
- 2026-12-23T00:59:35Z F1: released
- 2026-12-23T00:59:38Z F2: released
- 2026-12-23T01:08:33Z F2: gate failed at live stack (failure 1)
- 2026-12-23T00:00:00Z F2: gate failure 1 was the pipeline's (feature checks ran before F4); failure count reset
- 2026-12-23T03:36:48Z F1: MERGED 31411f6499 -> develop @ 2d472ff9a0
- 2026-12-23T03:37:10Z F2: MERGED 51e657e410 -> develop @ 6328a163cf
- 2026-12-23T03:37:17Z F3: released
- 2026-12-23T03:37:20Z F4: released
- 2026-12-23T03:40:16Z F3: MERGED c18cbfa2f1 -> develop @ cfd09dfe16
- 2026-12-23T03:47:44Z F4: MERGED f90ec4f320 -> develop @ ab28ed8f23
- 2026-12-23T03:47:51Z F5: released
- 2026-12-23T03:56:37Z F5: MERGED f29f41d901 -> develop @ 2189955af3

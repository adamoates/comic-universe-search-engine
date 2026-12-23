<?php

namespace App\Services;

use App\Models\ComicNotification;
use App\Models\TrackedItem;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Release checker for tracked items.
 *
 * Ports api/services/releaseChecker.js to Eloquent: the same upstream
 * reads through ComicVineService (volume/character/story-arc issue lists,
 * then per-issue details), the same camelCase release shape for
 * /api/releases/upcoming, and the same released_today / upcoming
 * notification rules the Express check produced.
 */
class ReleaseCheckerService
{
    public function __construct(
        private readonly ComicVineService $comicVine,
    ) {}

    /**
     * The tracked item's ten most recent issues, newest first, mapped to
     * the Express release shape. Issues without any date are dropped; an
     * upstream failure for this item yields [] (logged, not thrown).
     *
     * @return list<array<string, mixed>>
     */
    public function upcomingFor(TrackedItem $item): array
    {
        $today = now()->toDateString();

        try {
            $issues = $this->listIssues($item);
        } catch (Throwable $e) {
            Log::error("Failed to fetch issues for {$item->resource_type} {$item->comic_vine_id}: {$e->getMessage()}");

            return [];
        }

        $detailed = [];

        foreach (array_slice($issues, -10) as $issue) {
            try {
                $detail = $this->comicVine->issueDetail((int) $issue['id']);
            } catch (Throwable $e) {
                // Skip issues we can't fetch, like the Express version.
                continue;
            }

            if ($detail) {
                $detailed[] = $detail;
            }
        }

        $releases = [];

        foreach ($detailed as $detail) {
            $storeDate = $detail['store_date'] ?? null;
            $coverDate = $detail['cover_date'] ?? null;
            $date = $this->pickReleaseDate($storeDate, $coverDate);

            if ($date === null) {
                continue;
            }

            $releases[] = [
                'id' => $detail['id'],
                'name' => $detail['name'] ?: ($detail['volume']['name'] ?? null),
                'issueNumber' => $detail['issue_number'] ?? null,
                'storeDate' => $storeDate,
                'coverDate' => $coverDate,
                'image' => $detail['image'] ?? null,
                'deck' => $detail['deck'] ?? null,
                'volume' => $detail['volume'] ?? null,
                'isUpcoming' => $date >= $today,
                'trackedItemId' => $item->id,
                'trackedItemName' => $item->name,
            ];
        }

        usort(
            $releases,
            fn (array $a, array $b) => strcmp(
                $b['storeDate'] ?: $b['coverDate'] ?: '',
                $a['storeDate'] ?: $a['coverDate'] ?: '',
            ),
        );

        return $releases;
    }

    /**
     * The issues of a tracked volume released in the last 7 days
     * (today-6..today, release date = store date or cover date), in the
     * spec's Release shape, newest date first and ties by id descending.
     * Only volumes are scanned: characters and story arcs return []
     * without any HTTP call. A failing volume list or issue detail is
     * logged and skipped, never thrown.
     *
     * @return list<array<string, mixed>>
     */
    public function newThisWeekFor(TrackedItem $item): array
    {
        if ($item->resource_type !== 'volume') {
            return [];
        }

        $today = now()->toDateString();
        $weekStart = now()->subDays(6)->toDateString();

        try {
            $issues = $this->listIssues($item);
        } catch (Throwable $e) {
            Log::error("Failed to fetch issues for {$item->resource_type} {$item->comic_vine_id}: {$e->getMessage()}");

            return [];
        }

        $releases = [];

        foreach (array_slice($issues, -10) as $issue) {
            try {
                $detail = $this->comicVine->issueDetail((int) $issue['id']);
            } catch (Throwable $e) {
                // Skip issues we can't fetch, like upcomingFor().
                Log::error("Failed to fetch issue details for {$item->resource_type} {$item->comic_vine_id} issue {$issue['id']}: {$e->getMessage()}");

                continue;
            }

            if (! $detail) {
                continue;
            }

            $storeDate = $detail['store_date'] ?? null;
            $coverDate = $detail['cover_date'] ?? null;
            $releaseDate = $this->pickReleaseDate($storeDate, $coverDate);

            // Undated, older than the week, or still in the future: not
            // "new this week" (the upcoming flow covers the future).
            if ($releaseDate === null || $releaseDate < $weekStart || $releaseDate > $today) {
                continue;
            }

            $releases[] = [
                'id' => $detail['id'],
                'name' => $detail['name'] ?: ($detail['volume']['name'] ?? null),
                'issueNumber' => $detail['issue_number'] ?? null,
                'storeDate' => $storeDate,
                'coverDate' => $coverDate,
                'releaseDate' => $releaseDate,
                'image' => $detail['image'] ?? null,
                'volume' => $detail['volume'] ?? null,
                'volumeName' => ($detail['volume']['name'] ?? null) ?: $item->name,
                'trackedItemId' => $item->id,
            ];
        }

        return $this->sortNewThisWeek($releases);
    }

    /**
     * Every issue released in the last 7 days across all of the user's
     * tracked volumes, newest date first and ties by id descending.
     *
     * @return list<array<string, mixed>>
     */
    public function newThisWeek(User $user): array
    {
        $releases = [];

        foreach ($user->trackedItems as $item) {
            foreach ($this->newThisWeekFor($item) as $release) {
                $releases[] = $release;
            }
        }

        return $this->sortNewThisWeek($releases);
    }

    /**
     * Check one user's tracked items and return the notifications this
     * run created. A failing item is logged and skipped; the others are
     * still checked.
     *
     * @return Collection<int, ComicNotification>
     */
    public function checkForUser(User $user): Collection
    {
        $created = collect();
        $today = now()->toDateString();

        foreach ($user->trackedItems as $item) {
            try {
                $issues = $this->upcomingFor($item);

                foreach ($issues as $issue) {
                    $releaseDate = $issue['storeDate'] ?: $issue['coverDate'];

                    // Notify about issues releasing today or in the future,
                    // unless we already know this issue.
                    if ($releaseDate < $today) {
                        continue;
                    }

                    if ($item->latest_known_issue_id
                        && (string) $issue['id'] === (string) $item->latest_known_issue_id) {
                        continue;
                    }

                    $isToday = $releaseDate === $today;
                    $type = $isToday ? 'released_today' : 'upcoming';

                    // latest_known_issue_id only remembers the newest issue, so older upcoming
                    // issues would be notified again on every run. Skip any issue this user was
                    // already told about with the same type (released_today still follows upcoming).
                    $alreadyNotified = ComicNotification::where('user_id', $user->id)
                        ->where('resource_type', 'issue')
                        ->where('comic_vine_id', (string) $issue['id'])
                        ->where('type', $type)
                        ->exists();

                    if ($alreadyNotified) {
                        continue;
                    }

                    $created->push(ComicNotification::create([
                        'user_id' => $user->id,
                        'type' => $type,
                        'title' => $issue['name'].' #'.($issue['issueNumber'] ?: '?'),
                        'message' => $isToday
                            ? "New release today from \"{$item->name}\"!"
                            : "Upcoming release on {$releaseDate} from \"{$item->name}\"",
                        'resource_type' => 'issue',
                        'comic_vine_id' => (string) $issue['id'],
                        'release_date' => $releaseDate,
                        'image' => $issue['image'],
                        'read' => false,
                    ]));
                }

                // Update last checked and latest known issue, like Express:
                // the newest issue id after sorting, last_checked only when
                // there were no issues at all.
                $item->last_checked = now();

                if ($issues !== []) {
                    $item->latest_known_issue_id = (string) $issues[0]['id'];
                }

                $item->save();
            } catch (Throwable $e) {
                Log::error("Release check failed for {$item->name}: {$e->getMessage()}");
            }
        }

        foreach ($user->trackedItems as $item) {
            try {
                foreach ($this->newThisWeekFor($item) as $release) {
                    $notification = $this->notifyNewThisWeek($user, $item, $release);

                    if ($notification) {
                        $created->push($notification);
                    }
                }
            } catch (Throwable $e) {
                Log::error("New this week check failed for {$item->name}: {$e->getMessage()}");
            }
        }

        return $created;
    }

    /**
     * Create the new_this_week notification for a release unless the user
     * already has any notification for that issue. A concurrent run that
     * wins the unique index counts as already notified.
     *
     * @param  array<string, mixed>  $release
     */
    private function notifyNewThisWeek(User $user, TrackedItem $item, array $release): ?ComicNotification
    {
        $alreadyNotified = ComicNotification::where('user_id', $user->id)
            ->where('resource_type', 'issue')
            ->where('comic_vine_id', (string) $release['id'])
            ->exists();

        if ($alreadyNotified) {
            return null;
        }

        try {
            return ComicNotification::create([
                'user_id' => $user->id,
                'type' => 'new_this_week',
                'title' => $release['name'].' #'.($release['issueNumber'] ?: '?'),
                'message' => "New this week from \"{$item->name}\"",
                'resource_type' => 'issue',
                'comic_vine_id' => (string) $release['id'],
                'release_date' => $release['releaseDate'],
                'image' => $release['image'],
                'read' => false,
            ]);
        } catch (UniqueConstraintViolationException) {
            return null;
        }
    }

    /**
     * Check every user who tracks something; returns the total number of
     * notifications created.
     */
    public function checkAllUsers(): int
    {
        $total = 0;

        foreach (User::whereHas('trackedItems')->get() as $user) {
            $total += $this->checkForUser($user)->count();
        }

        return $total;
    }

    /**
     * Release date of an issue detail: the store date, or the cover date
     * when the store date is null/empty, or null when there is neither.
     */
    private function pickReleaseDate(?string $storeDate, ?string $coverDate): ?string
    {
        return $storeDate ?: $coverDate ?: null;
    }

    /**
     * Sort a release list by releaseDate descending, ties by id descending.
     *
     * @param  list<array<string, mixed>>  $releases
     * @return list<array<string, mixed>>
     */
    private function sortNewThisWeek(array $releases): array
    {
        usort(
            $releases,
            fn (array $a, array $b) => [$b['releaseDate'], $b['id']] <=> [$a['releaseDate'], $a['id']],
        );

        return $releases;
    }

    /**
     * The raw issue list of a tracked item, per resource type:
     * volumes and story arcs answer with `issues`, characters with
     * `issue_credits` (api/services/releaseChecker.js).
     *
     * @return list<array<string, mixed>>
     */
    private function listIssues(TrackedItem $item): array
    {
        $id = (int) $item->comic_vine_id;

        return match ($item->resource_type) {
            'volume' => $this->comicVine->volumeIssues($id)['issues'] ?? [],
            'character' => $this->comicVine->characterIssues($id)['issue_credits'] ?? [],
            'story_arc' => $this->comicVine->storyArcIssues($id)['issues'] ?? [],
            default => [],
        };
    }
}

<?php

namespace App\Services;

use App\Models\ComicNotification;
use App\Models\TrackedItem;
use App\Models\User;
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

            if (! $storeDate && ! $coverDate) {
                continue;
            }

            $date = $storeDate ?: $coverDate;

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

        return $created;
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

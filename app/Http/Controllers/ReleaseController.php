<?php

namespace App\Http\Controllers;

use App\Http\Requests\TrackItemRequest;
use App\Models\User;
use App\Services\ReleaseCheckerService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

/**
 * Per-user release tracking (T9), ported from api/routes/releases.js:
 * the same endpoints, response shapes and error messages, scoped to the
 * authenticated user. Upstream reads go through ReleaseCheckerService;
 * the merged upcoming list and the new-this-week list are cached per
 * user for 15 minutes, and track, untrack and the manual check clear
 * both.
 */
class ReleaseController extends Controller
{
    private const UPCOMING_CACHE_TTL = 900;

    public function __construct(private readonly ReleaseCheckerService $checker) {}

    /**
     * GET /api/releases/tracked — the user's tracked items, newest first.
     */
    public function tracked(Request $request): JsonResponse
    {
        $tracked = $request->user()
            ->trackedItems()
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->get();

        return response()->json(['tracked' => $tracked]);
    }

    /**
     * POST /api/releases/track — 201 with the tracked item. Tracking the
     * same comic_vine_id + resource_type again returns the existing item
     * (like Express) instead of hitting the unique index.
     */
    public function track(TrackItemRequest $request): JsonResponse
    {
        $user = $request->user();

        $item = $user->trackedItems()->firstOrCreate(
            [
                'comic_vine_id' => (string) $request->validated('comic_vine_id'),
                'resource_type' => $request->validated('resource_type'),
            ],
            [
                'name' => $request->validated('name'),
                'image' => $request->validated('image'),
                'publisher' => $request->validated('publisher'),
            ],
        );

        Cache::forget(self::upcomingCacheKey($user));
        Cache::forget(self::newThisWeekCacheKey($user));

        return response()->json($item, 201);
    }

    /**
     * DELETE /api/releases/track/{id} — always scoped to the user, so
     * another user's id is a 404, never a success.
     */
    public function untrack(Request $request, int $id): JsonResponse
    {
        $item = $request->user()->trackedItems()->where('id', $id)->first();

        if (! $item) {
            abort(404, 'Tracked item not found');
        }

        $item->delete();
        Cache::forget(self::upcomingCacheKey($request->user()));
        Cache::forget(self::newThisWeekCacheKey($request->user()));

        return response()->json(['success' => true]);
    }

    /**
     * GET /api/releases/upcoming — the merge of upcomingFor() across the
     * user's tracked items, newest first, cached per user for 15 minutes.
     */
    public function upcoming(Request $request): JsonResponse
    {
        $user = $request->user();

        $releases = Cache::remember(
            self::upcomingCacheKey($user),
            self::UPCOMING_CACHE_TTL,
            fn () => $this->mergeUpcoming($user),
        );

        return response()->json(['releases' => $releases]);
    }

    /**
     * GET /api/releases/new-this-week — the issues of the user's tracked
     * volumes released in the last 7 days (release-alerts spec), newest
     * date first, cached per user for 15 minutes.
     */
    public function newThisWeek(Request $request): JsonResponse
    {
        $user = $request->user();

        $releases = Cache::remember(
            self::newThisWeekCacheKey($user),
            self::UPCOMING_CACHE_TTL,
            fn () => $this->checker->newThisWeek($user),
        );

        return response()->json(['releases' => $releases]);
    }

    /**
     * POST /api/releases/check — the Express summary shape
     * {checked, newReleases, releases}, and forgets the cached lists.
     */
    public function check(Request $request): JsonResponse
    {
        $user = $request->user();

        $created = $this->checker->checkForUser($user);

        Cache::forget(self::upcomingCacheKey($user));
        Cache::forget(self::newThisWeekCacheKey($user));

        return response()->json([
            'checked' => $user->trackedItems()->count(),
            'newReleases' => $created->count(),
            'releases' => $created->values(),
        ]);
    }

    /**
     * Merge the upcoming issues of every tracked item and sort the
     * combined list newest first (api/routes/releases.js).
     *
     * @return list<array<string, mixed>>
     */
    private function mergeUpcoming(User $user): array
    {
        $all = [];

        foreach ($user->trackedItems()->get() as $item) {
            foreach ($this->checker->upcomingFor($item) as $release) {
                $all[] = $release;
            }
        }

        usort(
            $all,
            fn (array $a, array $b) => strcmp(
                $b['storeDate'] ?: $b['coverDate'] ?: '',
                $a['storeDate'] ?: $a['coverDate'] ?: '',
            ),
        );

        return $all;
    }

    private static function upcomingCacheKey(User $user): string
    {
        return "releases:upcoming:{$user->id}";
    }

    private static function newThisWeekCacheKey(User $user): string
    {
        return "releases:new-this-week:{$user->id}";
    }
}

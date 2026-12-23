<?php

use App\Models\ComicNotification;
use App\Models\TrackedItem;
use App\Models\User;
use App\Services\ReleaseCheckerService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Tests\TestCase;

/*
||--------------------------------------------------------------------------
|| ReleaseCheckerService
||--------------------------------------------------------------------------
||
|| Ports api/services/releaseChecker.js: upcomingFor() maps the last ten
|| issues of a tracked volume/character/story arc to the Express camelCase
|| release shape, and checkForUser()/checkAllUsers() create the
|| released_today / upcoming notifications the Express check produced.
||

*/

uses(TestCase::class, RefreshDatabase::class);

beforeEach(function () {
    config(['comic_vine.api_key' => 'test-key']);
    $this->travelTo('2026-12-22 12:00:00');
});

function issueDetailFixture(int $id, array $overrides = []): array
{
    return array_merge([
        'id' => $id,
        'name' => null,
        'issue_number' => $id,
        'store_date' => '2026-12-25',
        'cover_date' => '2026-02-25',
        'volume' => ['id' => 100, 'name' => 'Batman'],
        'image' => ['medium_url' => "https://comicvine.gamespot.com/13/medium.{$id}.jpg"],
        'deck' => "Deck for issue {$id}",
    ], $overrides);
}

/**
 * Fake the Comic Vine list endpoint plus per-issue detail calls, and
 * collect the issue ids that were requested for details (in order).
 */
function fakeComicVine(array $listResults, array $detailsById, array &$requestedIssueIds, string $listPattern = 'volume/4050-*'): void
{
    Http::fake([
        "comicvine.gamespot.com/api/{$listPattern}" => Http::response(['results' => $listResults]),
        'comicvine.gamespot.com/api/issue/4000-*' => function (Request $request) use (&$requestedIssueIds, $detailsById) {
            preg_match('#issue/4000-(\d+)#', $request->url(), $matches);
            $id = (int) ($matches[1] ?? 0);
            $requestedIssueIds[] = $id;

            return array_key_exists($id, $detailsById)
                ? Http::response(['results' => $detailsById[$id]])
                : Http::response(['results' => null]);
        },
    ]);
}

function trackedItem(string $type, string $comicVineId, string $name, ?int $userId = null): TrackedItem
{
    return TrackedItem::factory()->{$type}()->create([
        'user_id' => $userId ?? User::factory()->create()->id,
        'comic_vine_id' => $comicVineId,
        'name' => $name,
    ]);
}

it('reads volume issues from the issues key', function () {
    $item = trackedItem('volume', '100', 'Batman');
    $requested = [];
    fakeComicVine(
        ['issues' => [['id' => 1], ['id' => 2]], 'issue_credits' => [['id' => 99]]],
        [1 => issueDetailFixture(1), 2 => issueDetailFixture(2)],
        $requested,
    );

    $releases = app(ReleaseCheckerService::class)->upcomingFor($item);

    expect($requested)->toBe([1, 2]);
    expect($releases)->toHaveCount(2);
});

it('reads character issues from the issue_credits key', function () {
    $item = trackedItem('character', '300', 'Batman');
    $requested = [];
    fakeComicVine(
        ['issue_credits' => [['id' => 7]], 'issues' => [['id' => 99]]],
        [7 => issueDetailFixture(7)],
        $requested,
        'character/4005-*',
    );

    $releases = app(ReleaseCheckerService::class)->upcomingFor($item);

    expect($requested)->toBe([7]);
    expect($releases)->toHaveCount(1);
});

it('reads story arc issues from the issues key', function () {
    $item = trackedItem('storyArc', '500', 'Batman');
    $requested = [];
    fakeComicVine(
        ['issues' => [['id' => 5]]],
        [5 => issueDetailFixture(5)],
        $requested,
        'story_arc/4045-*',
    );

    $releases = app(ReleaseCheckerService::class)->upcomingFor($item);

    expect($requested)->toBe([5]);
    expect($releases)->toHaveCount(1);
});

it('only details the last ten issues', function () {
    $item = trackedItem('volume', '100', 'Batman');
    $requested = [];
    $ids = range(1, 12);
    fakeComicVine(
        ['issues' => array_map(fn (int $id) => ['id' => $id], $ids)],
        array_combine($ids, array_map(fn (int $id) => issueDetailFixture($id), $ids)),
        $requested,
    );

    $releases = app(ReleaseCheckerService::class)->upcomingFor($item);

    expect($requested)->toBe(range(3, 12));
    expect($releases)->toHaveCount(10);
});

it('maps the release shape, drops undated issues and sorts newest first', function () {
    $item = trackedItem('volume', '100', 'Batman');
    $requested = [];
    fakeComicVine(
        ['issues' => [['id' => 11], ['id' => 12], ['id' => 13], ['id' => 14]]],
        [
            11 => issueDetailFixture(11, ['store_date' => '2026-12-20', 'cover_date' => '2026-10-20', 'issue_number' => null]),
            12 => issueDetailFixture(12, ['store_date' => '2026-12-22']),
            13 => issueDetailFixture(13),
            14 => issueDetailFixture(14, ['store_date' => null, 'cover_date' => null]),
        ],
        $requested,
    );

    $releases = app(ReleaseCheckerService::class)->upcomingFor($item);

    expect(array_column($releases, 'id'))->toBe([13, 12, 11]);
    expect(array_keys($releases[0]))->toBe([
        'id', 'name', 'issueNumber', 'storeDate', 'coverDate',
        'image', 'deck', 'volume', 'isUpcoming', 'trackedItemId', 'trackedItemName',
    ]);
    expect($releases[0])->toMatchArray([
        'name' => 'Batman',
        'issueNumber' => 13,
        'storeDate' => '2026-12-25',
        'coverDate' => '2026-02-25',
        'image' => ['medium_url' => 'https://comicvine.gamespot.com/13/medium.13.jpg'],
        'deck' => 'Deck for issue 13',
        'volume' => ['id' => 100, 'name' => 'Batman'],
        'isUpcoming' => true,
        'trackedItemId' => $item->id,
        'trackedItemName' => 'Batman',
    ]);
    // A store date of today still counts as upcoming (>= today).
    expect($releases[1]['isUpcoming'])->toBeTrue();
    // Past issues stay in the list but are flagged as not upcoming, and
    // fall back to the volume name with a null issue number.
    expect($releases[2]['isUpcoming'])->toBeFalse();
    expect($releases[2]['name'])->toBe('Batman');
    expect($releases[2]['issueNumber'])->toBeNull();
});

it('returns an empty list and logs when the upstream fetch fails', function () {
    Log::shouldReceive('error')
        ->once()
        ->with('Failed to fetch issues for volume 200: Failed to fetch from Comic Vine');
    Http::fake([
        'comicvine.gamespot.com/api/volume/4050-200*' => Http::response('error', 500),
    ]);

    $item = trackedItem('volume', '200', 'Broken');

    expect(app(ReleaseCheckerService::class)->upcomingFor($item))->toBe([]);
});

it('creates released_today and upcoming notifications and updates the tracked item', function () {
    $user = User::factory()->create();
    $item = trackedItem('volume', '100', 'Batman', $user->id);
    $requested = [];
    fakeComicVine(
        ['issues' => [['id' => 11], ['id' => 12], ['id' => 13]]],
        [
            11 => issueDetailFixture(11, ['store_date' => '2026-12-10', 'cover_date' => '2026-10-20']),
            12 => issueDetailFixture(12, ['store_date' => '2026-12-22']),
            13 => issueDetailFixture(13),
        ],
        $requested,
    );

    $created = app(ReleaseCheckerService::class)->checkForUser($user);

    expect($created)->toHaveCount(2);

    $today = $created->firstWhere('type', 'released_today');
    expect($today->title)->toBe('Batman #12');
    expect($today->message)->toBe('New release today from "Batman"!');
    expect($today->user_id)->toBe($user->id);
    expect($today->resource_type)->toBe('issue');
    expect($today->comic_vine_id)->toBe('12');
    expect($today->release_date->toDateString())->toBe('2026-12-22');
    expect($today->image)->toBe(['medium_url' => 'https://comicvine.gamespot.com/13/medium.12.jpg']);
    expect($today->read)->toBeFalse();

    $upcoming = $created->firstWhere('type', 'upcoming');
    expect($upcoming->title)->toBe('Batman #13');
    expect($upcoming->message)->toBe('Upcoming release on 2026-12-25 from "Batman"');

    $item->refresh();
    expect($item->last_checked)->not->toBeNull();
    expect($item->latest_known_issue_id)->toBe('13');
});

it('creates nothing on a second run when there is no new issue', function () {
    $user = User::factory()->create();
    trackedItem('volume', '100', 'Batman', $user->id);
    $requested = [];
    fakeComicVine(
        ['issues' => [['id' => 11], ['id' => 13]]],
        [
            11 => issueDetailFixture(11, ['store_date' => '2026-12-10', 'cover_date' => '2026-10-20']),
            13 => issueDetailFixture(13),
        ],
        $requested,
    );

    $service = app(ReleaseCheckerService::class);

    expect($service->checkForUser($user))->toHaveCount(1);
    expect($service->checkForUser($user))->toHaveCount(0);
});

it('keeps checking the other items when one fails', function () {
    $user = User::factory()->create();
    $broken = trackedItem('volume', '200', 'Broken', $user->id);
    $healthy = trackedItem('character', '300', 'Batgirl', $user->id);

    Http::fake([
        'comicvine.gamespot.com/api/volume/4050-200*' => Http::response('error', 500),
        'comicvine.gamespot.com/api/character/4005-300*' => Http::response([
            'results' => ['issue_credits' => [['id' => 21]]],
        ]),
        'comicvine.gamespot.com/api/issue/4000-21*' => Http::response([
            'results' => issueDetailFixture(21),
        ]),
    ]);

    $created = app(ReleaseCheckerService::class)->checkForUser($user);

    expect($created)->toHaveCount(1);
    expect($created->first()->user_id)->toBe($user->id);

    $broken->refresh();
    expect($broken->last_checked)->not->toBeNull();
    expect($broken->latest_known_issue_id)->toBeNull();

    $healthy->refresh();
    expect($healthy->latest_known_issue_id)->toBe('21');
});

it('never writes notifications or last_checked for another user', function () {
    $userA = User::factory()->create();
    $userB = User::factory()->create();
    $itemA = trackedItem('volume', '100', 'A item', $userA->id);
    $itemB = trackedItem('volume', '100', 'B item', $userB->id);
    $requested = [];
    fakeComicVine(
        ['issues' => [['id' => 13]]],
        [13 => issueDetailFixture(13)],
        $requested,
    );

    $created = app(ReleaseCheckerService::class)->checkForUser($userA);

    expect($created->pluck('user_id')->unique()->all())->toBe([$userA->id]);
    expect($created->first()->message)->toContain('"A item"');

    $itemB->refresh();
    expect($itemB->last_checked)->toBeNull();
    expect($itemA->refresh()->last_checked)->not->toBeNull();
});

it('counts notifications created across all users', function () {
    $userA = User::factory()->create();
    $userB = User::factory()->create();
    trackedItem('volume', '100', 'A item', $userA->id);
    trackedItem('volume', '100', 'B item', $userB->id);
    $requested = [];
    fakeComicVine(
        ['issues' => [['id' => 13]]],
        [13 => issueDetailFixture(13)],
        $requested,
    );

    expect(app(ReleaseCheckerService::class)->checkAllUsers())->toBe(2);
});

it('does not notify the same upcoming issue twice when several are upcoming', function () {
    $item = trackedItem('volume', '100', 'Batman');
    $requested = [];
    fakeComicVine(
        ['issues' => [['id' => 1], ['id' => 2]]],
        [
            1 => issueDetailFixture(1, ['store_date' => '2026-12-30']),
            2 => issueDetailFixture(2, ['store_date' => '2027-01-06']),
        ],
        $requested,
    );
    $checker = app(ReleaseCheckerService::class);

    expect($checker->checkForUser($item->user))->toHaveCount(2);
    expect($checker->checkForUser($item->user->fresh()))->toHaveCount(0);
    expect(ComicNotification::count())->toBe(2);
});

it('sends released_today on release day after an earlier upcoming notice', function () {
    $item = trackedItem('volume', '100', 'Batman');
    $requested = [];
    fakeComicVine(['issues' => [['id' => 1]]], [1 => issueDetailFixture(1, ['store_date' => '2026-12-24'])], $requested);
    $checker = app(ReleaseCheckerService::class);

    $checker->checkForUser($item->user);
    $item->fresh()->update(['latest_known_issue_id' => null]);
    $this->travelTo('2026-12-24 09:00:00');

    expect($checker->checkForUser($item->user->fresh())->pluck('type')->all())->toBe(['released_today']);
});

/*
|||--------------------------------------------------------------------------
||| newThisWeekFor() / newThisWeek() — F2
|||--------------------------------------------------------------------------
|||
||| "This week" is the 7-day window today-6..today (release date =
||| store_date, falling back to cover_date). Volumes only; characters and
||| story arcs are skipped without any HTTP call.

*/

it('includes store date 2026-12-17 and 2026-12-23 and excludes 2026-12-16 and 2026-12-24', function () {
    $this->travelTo('2026-12-23 12:00:00');
    $item = trackedItem('volume', '100', 'Batman');
    $requested = [];
    fakeComicVine(
        ['issues' => [['id' => 1], ['id' => 2], ['id' => 3], ['id' => 4]]],
        [
            1 => issueDetailFixture(1, ['store_date' => '2026-12-17']),
            2 => issueDetailFixture(2, ['store_date' => '2026-12-23']),
            3 => issueDetailFixture(3, ['store_date' => '2026-12-16']),
            4 => issueDetailFixture(4, ['store_date' => '2026-12-24']),
        ],
        $requested,
    );

    $releases = app(ReleaseCheckerService::class)->newThisWeekFor($item);

    // Newest date first; 12-16 is before the window, 12-24 is in the future.
    expect(array_column($releases, 'id'))->toBe([2, 1]);
    expect(array_keys($releases[0]))->toBe([
        'id', 'name', 'issueNumber', 'storeDate', 'coverDate', 'releaseDate',
        'image', 'volume', 'volumeName', 'trackedItemId',
    ]);
    expect($releases[0])->toMatchArray([
        'name' => 'Batman',
        'issueNumber' => 2,
        'storeDate' => '2026-12-23',
        'coverDate' => '2026-02-25',
        'releaseDate' => '2026-12-23',
        'image' => ['medium_url' => 'https://comicvine.gamespot.com/13/medium.2.jpg'],
        'volume' => ['id' => 100, 'name' => 'Batman'],
        'volumeName' => 'Batman',
        'trackedItemId' => $item->id,
    ]);
});

it('uses the cover date when the store date is null and ignores issues with no dates', function () {
    $this->travelTo('2026-12-23 12:00:00');
    $item = trackedItem('volume', '100', 'Batman');
    $requested = [];
    fakeComicVine(
        ['issues' => [['id' => 1], ['id' => 2]]],
        [
            1 => issueDetailFixture(1, ['store_date' => null, 'cover_date' => '2026-12-20']),
            2 => issueDetailFixture(2, ['store_date' => null, 'cover_date' => null]),
        ],
        $requested,
    );

    $releases = app(ReleaseCheckerService::class)->newThisWeekFor($item);

    expect(array_column($releases, 'id'))->toBe([1]);
    expect($releases[0]['storeDate'])->toBeNull();
    expect($releases[0]['releaseDate'])->toBe('2026-12-20');
});

it('skips character and story_arc items without any HTTP request', function () {
    Http::fake();
    $character = trackedItem('character', '300', 'Batgirl');
    $arc = trackedItem('storyArc', '500', 'Gotham Central');

    $service = app(ReleaseCheckerService::class);

    expect($service->newThisWeekFor($character))->toBe([]);
    expect($service->newThisWeekFor($arc))->toBe([]);
    expect($service->newThisWeek($character->user))->toBe([]);

    Http::assertNothingSent();
});

it('keeps the other issues when one issue detail fails', function () {
    $this->travelTo('2026-12-23 12:00:00');
    $item = trackedItem('volume', '100', 'Batman');
    Http::fake([
        'comicvine.gamespot.com/api/volume/4050-100*' => Http::response([
            'results' => ['issues' => [['id' => 1], ['id' => 2]]],
        ]),
        'comicvine.gamespot.com/api/issue/4000-1*' => Http::response([
            'results' => issueDetailFixture(1, ['store_date' => '2026-12-22']),
        ]),
        'comicvine.gamespot.com/api/issue/4000-2*' => Http::response('error', 500),
    ]);

    $releases = app(ReleaseCheckerService::class)->newThisWeekFor($item);

    expect(array_column($releases, 'id'))->toBe([1]);
});

it('returns an empty list when the volume issue list fails', function () {
    Log::shouldReceive('error')
        ->once()
        ->with('Failed to fetch issues for volume 200: Failed to fetch from Comic Vine');
    Http::fake([
        'comicvine.gamespot.com/api/volume/4050-200*' => Http::response('error', 500),
    ]);

    $item = trackedItem('volume', '200', 'Broken');

    expect(app(ReleaseCheckerService::class)->newThisWeekFor($item))->toBe([]);
});

it('falls back volumeName to the tracked item name and name to the volume name', function () {
    $this->travelTo('2026-12-23 12:00:00');
    $item = trackedItem('volume', '100', 'Batman');
    $requested = [];
    fakeComicVine(
        ['issues' => [['id' => 1], ['id' => 2]]],
        [
            // No volume at all: volumeName falls back to the tracked item name.
            1 => issueDetailFixture(1, ['store_date' => '2026-12-21', 'name' => null, 'volume' => null]),
            // No issue name: name falls back to the volume name.
            2 => issueDetailFixture(2, ['store_date' => '2026-12-22', 'name' => null, 'volume' => ['id' => 100, 'name' => 'Batman']]),
        ],
        $requested,
    );

    $releases = app(ReleaseCheckerService::class)->newThisWeekFor($item);

    expect($releases[0]['id'])->toBe(2);
    expect($releases[0]['name'])->toBe('Batman');
    expect($releases[0]['volumeName'])->toBe('Batman');
    expect($releases[1]['name'])->toBeNull();
    expect($releases[1]['volumeName'])->toBe('Batman');
    expect($releases[1]['volume'])->toBeNull();
});

it('only details the last ten issues for new this week too', function () {
    $this->travelTo('2026-12-23 12:00:00');
    $item = trackedItem('volume', '100', 'Batman');
    $requested = [];
    $ids = range(1, 12);
    fakeComicVine(
        ['issues' => array_map(fn (int $id) => ['id' => $id], $ids)],
        array_combine($ids, array_map(fn (int $id) => issueDetailFixture($id, ['store_date' => '2026-12-22']), $ids)),
        $requested,
    );

    $releases = app(ReleaseCheckerService::class)->newThisWeekFor($item);

    expect($requested)->toBe(range(3, 12));
    expect($releases)->toHaveCount(10);
});

it('merges the user volumes newest first, ties by id descending', function () {
    $this->travelTo('2026-12-23 12:00:00');
    $user = User::factory()->create();
    trackedItem('volume', '100', 'Batman', $user->id);
    trackedItem('volume', '101', 'Robin', $user->id);
    trackedItem('character', '300', 'Batgirl', $user->id);
    Http::fake([
        'comicvine.gamespot.com/api/volume/4050-100*' => Http::response([
            'results' => ['issues' => [['id' => 1], ['id' => 2]]],
        ]),
        'comicvine.gamespot.com/api/volume/4050-101*' => Http::response([
            'results' => ['issues' => [['id' => 3], ['id' => 4]]],
        ]),
        'comicvine.gamespot.com/api/issue/4000-1*' => Http::response([
            'results' => issueDetailFixture(1, ['store_date' => '2026-12-20', 'volume' => ['id' => 100, 'name' => 'Batman']]),
        ]),
        'comicvine.gamespot.com/api/issue/4000-2*' => Http::response([
            'results' => issueDetailFixture(2, ['store_date' => '2026-12-22', 'volume' => ['id' => 100, 'name' => 'Batman']]),
        ]),
        'comicvine.gamespot.com/api/issue/4000-3*' => Http::response([
            'results' => issueDetailFixture(3, ['store_date' => '2026-12-22', 'volume' => ['id' => 101, 'name' => 'Robin']]),
        ]),
        'comicvine.gamespot.com/api/issue/4000-4*' => Http::response([
            'results' => issueDetailFixture(4, ['store_date' => '2026-12-18', 'volume' => ['id' => 101, 'name' => 'Robin']]),
        ]),
    ]);

    $releases = app(ReleaseCheckerService::class)->newThisWeek($user);

    // 22nd: ids 3 then 2 (id desc tie-break); then 20th; then 18th.
    expect(array_column($releases, 'id'))->toBe([3, 2, 1, 4]);
    expect(array_column($releases, 'releaseDate'))->toBe(['2026-12-22', '2026-12-22', '2026-12-20', '2026-12-18']);
});

it('creates one new_this_week notification per issue', function () {
    $this->travelTo('2026-12-23 12:00:00');
    $user = User::factory()->create();
    trackedItem('volume', '100', 'Batman', $user->id);
    $requested = [];
    fakeComicVine(
        ['issues' => [['id' => 1], ['id' => 2], ['id' => 3]]],
        [
            1 => issueDetailFixture(1, ['store_date' => '2026-12-20', 'issue_number' => '1']),
            2 => issueDetailFixture(2, ['store_date' => null, 'cover_date' => '2026-12-22', 'issue_number' => null, 'name' => 'Second']),
            3 => issueDetailFixture(3, ['store_date' => '2026-12-01', 'cover_date' => '2026-12-01']),
        ],
        $requested,
    );

    $created = app(ReleaseCheckerService::class)->checkForUser($user);

    expect($created)->toHaveCount(2)
        ->and($created->pluck('type')->unique()->all())->toBe(['new_this_week']);

    $first = $created->firstWhere('comic_vine_id', '1');
    expect($first->title)->toBe('Batman #1')
        ->and($first->message)->toBe('New this week from "Batman"')
        ->and($first->user_id)->toBe($user->id)
        ->and($first->resource_type)->toBe('issue')
        ->and($first->release_date->toDateString())->toBe('2026-12-20')
        ->and($first->image)->toBe(['medium_url' => 'https://comicvine.gamespot.com/13/medium.1.jpg'])
        ->and($first->read)->toBeFalse();

    $second = $created->firstWhere('comic_vine_id', '2');
    expect($second->title)->toBe('Second #?')
        ->and($second->release_date->toDateString())->toBe('2026-12-22');
});

it('creates no new_this_week notification on a second run', function () {
    $this->travelTo('2026-12-23 12:00:00');
    $user = User::factory()->create();
    trackedItem('volume', '100', 'Batman', $user->id);
    $requested = [];
    fakeComicVine(
        ['issues' => [['id' => 1], ['id' => 2]]],
        [
            1 => issueDetailFixture(1, ['store_date' => '2026-12-20']),
            2 => issueDetailFixture(2, ['store_date' => '2026-12-21']),
        ],
        $requested,
    );
    $service = app(ReleaseCheckerService::class);

    expect($service->checkForUser($user))->toHaveCount(2);
    expect(ComicNotification::count())->toBe(2);

    expect($service->checkForUser($user))->toHaveCount(0);
    expect(ComicNotification::count())->toBe(2);
});

it('skips an issue the user already has an upcoming or released_today notification for', function () {
    $this->travelTo('2026-12-23 12:00:00');
    $user = User::factory()->create();
    trackedItem('volume', '100', 'Batman', $user->id);
    ComicNotification::factory()->create([
        'user_id' => $user->id, 'type' => 'upcoming', 'resource_type' => 'issue', 'comic_vine_id' => '1',
    ]);
    ComicNotification::factory()->create([
        'user_id' => $user->id, 'type' => 'released_today', 'resource_type' => 'issue', 'comic_vine_id' => '2',
    ]);
    $requested = [];
    fakeComicVine(
        ['issues' => [['id' => 1], ['id' => 2], ['id' => 3]]],
        [
            1 => issueDetailFixture(1, ['store_date' => '2026-12-20']),
            2 => issueDetailFixture(2, ['store_date' => '2026-12-21']),
            3 => issueDetailFixture(3, ['store_date' => '2026-12-22']),
        ],
        $requested,
    );

    $created = app(ReleaseCheckerService::class)->checkForUser($user);

    expect($created->pluck('comic_vine_id')->all())->toBe(['3'])
        ->and(ComicNotification::where('type', 'new_this_week')->count())->toBe(1);
});

it('does not notify user B about user A\'s tracked volume', function () {
    $this->travelTo('2026-12-23 12:00:00');
    $a = User::factory()->create();
    $b = User::factory()->create();
    trackedItem('volume', '100', 'Batman', $a->id);
    $requested = [];
    fakeComicVine(
        ['issues' => [['id' => 1]]],
        [1 => issueDetailFixture(1, ['store_date' => '2026-12-21'])],
        $requested,
    );

    expect(app(ReleaseCheckerService::class)->checkForUser($b))->toHaveCount(0);
    expect(ComicNotification::where('user_id', $b->id)->count())->toBe(0);

    expect(app(ReleaseCheckerService::class)->checkForUser($a))->toHaveCount(1);
    expect(ComicNotification::where('user_id', $a->id)->count())->toBe(1);
});

it('treats a unique index violation as already notified', function () {
    $this->travelTo('2026-12-23 12:00:00');
    $user = User::factory()->create();
    trackedItem('volume', '100', 'Batman', $user->id);
    $requested = [];
    fakeComicVine(
        ['issues' => [['id' => 1]]],
        [1 => issueDetailFixture(1, ['store_date' => '2026-12-21'])],
        $requested,
    );

    // A concurrent run inserts the row between our existence check and
    // our insert.
    $raced = false;
    ComicNotification::creating(function (ComicNotification $n) use (&$raced) {
        if (! $raced) {
            $raced = true;
            DB::table('comic_notifications')->insert([
                'user_id' => $n->user_id, 'type' => $n->type, 'title' => 'raced', 'message' => 'raced',
                'resource_type' => 'issue', 'comic_vine_id' => $n->comic_vine_id,
                'created_at' => now(), 'updated_at' => now(),
            ]);
        }
    });

    expect(app(ReleaseCheckerService::class)->checkForUser($user))->toHaveCount(0);
    expect(ComicNotification::count())->toBe(1);
});

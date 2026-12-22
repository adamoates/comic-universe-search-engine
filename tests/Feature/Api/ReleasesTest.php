<?php

use App\Models\ComicNotification;
use App\Models\TrackedItem;
use App\Models\User;
use App\Services\ReleaseCheckerService;
use Illuminate\Support\Facades\Cache;

/*
|--------------------------------------------------------------------------
| Release tracking endpoints (T9)
|
| GET /api/releases/tracked, POST /api/releases/track,
| DELETE /api/releases/track/{id}, GET /api/releases/upcoming,
| POST /api/releases/check. All auth:sanctum and per-user; messages come
| from api/routes/releases.js, the upcoming merge and cache from the T9
| ticket. ReleaseCheckerService is always mocked.
|--------------------------------------------------------------------------
*/

test('guests get 401 on every release endpoint', function () {
    $this->getJson('/api/releases/tracked')->assertStatus(401);
    $this->postJson('/api/releases/track', [])->assertStatus(401);
    $this->deleteJson('/api/releases/track/1')->assertStatus(401);
    $this->getJson('/api/releases/upcoming')->assertStatus(401);
    $this->postJson('/api/releases/check')->assertStatus(401);
});

test('track creates a tracked item for the user', function () {
    $user = User::factory()->create();

    $this->actingAs($user, 'sanctum')
        ->postJson('/api/releases/track', [
            'comic_vine_id' => '3005',
            'resource_type' => 'volume',
            'name' => 'Batman',
            'image' => 'https://example.com/batman.jpg',
            'publisher' => 'DC',
        ])
        ->assertCreated()
        ->assertJsonPath('user_id', $user->id)
        ->assertJsonPath('comic_vine_id', '3005')
        ->assertJsonPath('resource_type', 'volume')
        ->assertJsonPath('name', 'Batman')
        ->assertJsonPath('image', 'https://example.com/batman.jpg')
        ->assertJsonPath('publisher', 'DC');

    $this->assertDatabaseHas('tracked_items', [
        'user_id' => $user->id,
        'comic_vine_id' => '3005',
        'resource_type' => 'volume',
        'name' => 'Batman',
    ]);
});

test('track accepts the camelCase body and casts the id to a string', function () {
    $user = User::factory()->create();

    $this->actingAs($user, 'sanctum')
        ->postJson('/api/releases/track', [
            'comicVineId' => 12345,
            'resourceType' => 'character',
            'name' => 'Batman',
        ])
        ->assertCreated()
        ->assertJsonPath('comic_vine_id', '12345')
        ->assertJsonPath('resource_type', 'character');

    $this->assertDatabaseHas('tracked_items', [
        'user_id' => $user->id,
        'comic_vine_id' => '12345',
        'resource_type' => 'character',
    ]);
});

test('track extracts the image url from an image object', function () {
    $user = User::factory()->create();

    $this->actingAs($user, 'sanctum')
        ->postJson('/api/releases/track', [
            'comic_vine_id' => '1',
            'resource_type' => 'volume',
            'name' => 'With medium',
            'image' => ['medium_url' => 'medium.jpg', 'small_url' => 'small.jpg'],
        ])
        ->assertCreated()
        ->assertJsonPath('image', 'medium.jpg');

    $this->actingAs($user, 'sanctum')
        ->postJson('/api/releases/track', [
            'comic_vine_id' => '2',
            'resource_type' => 'volume',
            'name' => 'Small only',
            'image' => ['small_url' => 'small.jpg'],
        ])
        ->assertCreated()
        ->assertJsonPath('image', 'small.jpg');
});

test('track rejects missing fields with the express message', function () {
    $user = User::factory()->create();

    $this->actingAs($user, 'sanctum')
        ->postJson('/api/releases/track', ['name' => 'Batman'])
        ->assertStatus(422)
        ->assertJsonPath('error', 'comicVineId, resourceType, and name are required');
});

test('track rejects an unknown resource type with the express message', function () {
    $user = User::factory()->create();

    $this->actingAs($user, 'sanctum')
        ->postJson('/api/releases/track', [
            'comic_vine_id' => '1',
            'resource_type' => 'weapon',
            'name' => 'Batman',
        ])
        ->assertStatus(422)
        ->assertJsonPath('error', 'Invalid resourceType. Allowed: volume, character, story_arc');
});

test('tracking the same item twice returns the existing one with 201 and no second row', function () {
    $user = User::factory()->create();

    $first = $this->actingAs($user, 'sanctum')
        ->postJson('/api/releases/track', [
            'comic_vine_id' => '3005',
            'resource_type' => 'volume',
            'name' => 'Batman',
        ])
        ->assertCreated()
        ->json('id');

    $this->actingAs($user, 'sanctum')
        ->postJson('/api/releases/track', [
            'comic_vine_id' => '3005',
            'resource_type' => 'volume',
            'name' => 'Batman',
        ])
        ->assertCreated()
        ->assertJsonPath('id', $first);

    $this->assertSame(1, TrackedItem::where('user_id', $user->id)->count());
});

test('the same comic vine id under a different resource type is a separate item', function () {
    $user = User::factory()->create();

    foreach (['volume', 'character'] as $type) {
        $this->actingAs($user, 'sanctum')
            ->postJson('/api/releases/track', [
                'comic_vine_id' => '3005',
                'resource_type' => $type,
                'name' => 'Batman',
            ])
            ->assertCreated();
    }

    $this->assertSame(2, TrackedItem::where('user_id', $user->id)->count());
});

test("the tracked list shows only the user's items, newest first", function () {
    $user = User::factory()->create();
    $other = User::factory()->create();

    $older = TrackedItem::factory()->for($user)->create(['name' => 'Older']);
    $newer = TrackedItem::factory()->for($user)->create(['name' => 'Newer']);
    TrackedItem::factory()->for($other)->create(['name' => "Someone else's"]);

    $this->actingAs($user, 'sanctum')
        ->getJson('/api/releases/tracked')
        ->assertOk()
        ->assertJsonCount(2, 'tracked')
        ->assertJsonPath('tracked.0.id', $newer->id)
        ->assertJsonPath('tracked.1.id', $older->id);
});

test('untrack removes the user\'s own item', function () {
    $user = User::factory()->create();
    $item = TrackedItem::factory()->for($user)->create();

    $this->actingAs($user, 'sanctum')
        ->deleteJson("/api/releases/track/{$item->id}")
        ->assertOk()
        ->assertExactJson(['success' => true]);

    $this->assertDatabaseMissing('tracked_items', ['id' => $item->id]);
});

test('untracking another user\'s item is 404 and the row survives', function () {
    $user = User::factory()->create();
    $other = User::factory()->create();
    $item = TrackedItem::factory()->for($other)->create();

    $this->actingAs($user, 'sanctum')
        ->deleteJson("/api/releases/track/{$item->id}")
        ->assertNotFound()
        ->assertExactJson(['error' => 'Tracked item not found']);

    $this->assertDatabaseHas('tracked_items', ['id' => $item->id]);
});

test('upcoming merges tracked items newest first and caches per user', function () {
    $user = User::factory()->create();
    TrackedItem::factory()->for($user)->create();

    // The service answers per item already sorted; the controller merge
    // must re-sort the combined list newest first (api/routes/releases.js).
    $releases = [
        ['id' => 1, 'name' => 'Older issue', 'storeDate' => '2026-12-01', 'coverDate' => null],
        ['id' => 2, 'name' => 'Newer issue', 'storeDate' => '2026-12-20', 'coverDate' => null],
    ];

    $checker = $this->mock(ReleaseCheckerService::class);
    $checker->shouldReceive('upcomingFor')->once()->andReturn($releases);

    $this->actingAs($user, 'sanctum')
        ->getJson('/api/releases/upcoming')
        ->assertOk()
        ->assertJsonCount(2, 'releases')
        ->assertJsonPath('releases.0.name', 'Newer issue')
        ->assertJsonPath('releases.1.name', 'Older issue');

    // Second request is served from the per-user cache; the service ran once.
    $this->actingAs($user, 'sanctum')
        ->getJson('/api/releases/upcoming')
        ->assertOk()
        ->assertJsonCount(2, 'releases');

    $this->assertTrue(Cache::has("releases:upcoming:{$user->id}"));
});

test('the upcoming cache is per user', function () {
    $alice = User::factory()->create();
    $bob = User::factory()->create();
    TrackedItem::factory()->for($alice)->create();
    TrackedItem::factory()->for($bob)->create();

    $aliceReleases = [['id' => 1, 'name' => "Alice's issue", 'storeDate' => '2026-12-20', 'coverDate' => null]];
    $bobReleases = [['id' => 2, 'name' => "Bob's issue", 'storeDate' => '2026-12-10', 'coverDate' => null]];

    $checker = $this->mock(ReleaseCheckerService::class);
    $checker->shouldReceive('upcomingFor')->andReturnUsing(function (TrackedItem $item) use ($alice, $aliceReleases, $bobReleases) {
        return $item->user_id === $alice->id ? $aliceReleases : $bobReleases;
    });

    $this->actingAs($alice, 'sanctum')
        ->getJson('/api/releases/upcoming')
        ->assertOk()
        ->assertJsonPath('releases.0.name', "Alice's issue");

    $this->actingAs($bob, 'sanctum')
        ->getJson('/api/releases/upcoming')
        ->assertOk()
        ->assertJsonPath('releases.0.name', "Bob's issue");
});

test('check returns the express summary shape', function () {
    $user = User::factory()->create();
    TrackedItem::factory()->for($user)->create();
    TrackedItem::factory()->for($user)->create();

    $notifications = ComicNotification::factory()->for($user)->count(2)->create();

    $checker = $this->mock(ReleaseCheckerService::class);
    $checker->shouldReceive('checkForUser')
        ->once()
        ->andReturnUsing(fn (User $u) => $notifications->where('user_id', $u->id)->values());

    $this->actingAs($user, 'sanctum')
        ->postJson('/api/releases/check')
        ->assertOk()
        ->assertJsonPath('checked', 2)
        ->assertJsonPath('newReleases', 2)
        ->assertJsonCount(2, 'releases')
        ->assertJsonPath('releases.0.title', $notifications[0]->title)
        ->assertJsonPath('releases.1.title', $notifications[1]->title);
});

test('check forgets the upcoming cache', function () {
    $user = User::factory()->create();
    TrackedItem::factory()->for($user)->create();

    Cache::put("releases:upcoming:{$user->id}", [['id' => 1]], 900);
    $this->assertTrue(Cache::has("releases:upcoming:{$user->id}"));

    $checker = $this->mock(ReleaseCheckerService::class);
    $checker->shouldReceive('checkForUser')->once()->andReturn(collect());

    $this->actingAs($user, 'sanctum')
        ->postJson('/api/releases/check')
        ->assertOk()
        ->assertJsonPath('checked', 1)
        ->assertJsonPath('newReleases', 0)
        ->assertJsonCount(0, 'releases');

    $this->assertFalse(Cache::has("releases:upcoming:{$user->id}"));
});

test('tracking or untracking an item clears the cached upcoming list', function () {
    $user = User::factory()->create();
    Cache::put("releases:upcoming:{$user->id}", [['id' => 9]], 900);

    $id = $this->actingAs($user, 'sanctum')
        ->postJson('/api/releases/track', ['comicVineId' => '4050', 'resourceType' => 'volume', 'name' => 'Saga'])
        ->assertCreated()
        ->json('id');
    expect(Cache::has("releases:upcoming:{$user->id}"))->toBeFalse();

    Cache::put("releases:upcoming:{$user->id}", [['id' => 9]], 900);
    $this->actingAs($user, 'sanctum')->deleteJson("/api/releases/track/{$id}")->assertOk();
    expect(Cache::has("releases:upcoming:{$user->id}"))->toBeFalse();
});

test('track rejects malformed ids and images with 422 instead of crashing', function (array $body) {
    $user = User::factory()->create();

    $this->actingAs($user, 'sanctum')
        ->postJson('/api/releases/track', array_merge(['resourceType' => 'volume', 'name' => 'Saga', 'comicVineId' => '4050'], $body))
        ->assertStatus(422)
        ->assertJsonStructure(['error']);

    expect(TrackedItem::count())->toBe(0);
})->with([
    'array id' => [['comicVineId' => ['x']]],
    'non-numeric id' => [['comicVineId' => 'abc']],
    'numeric image' => [['image' => 42]],
    'overlong name' => [['name' => str_repeat('a', 256)]],
]);

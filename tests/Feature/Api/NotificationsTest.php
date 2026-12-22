<?php

use App\Models\ComicNotification;
use App\Models\User;
use Illuminate\Support\Facades\Artisan;

/*
|--------------------------------------------------------------------------
| Notification endpoints (T10)
|
| GET /api/releases/notifications, PUT /api/releases/notifications/{id}/read,
| PUT /api/releases/notifications/read-all. All auth:sanctum and per-user;
| response shapes and the "Notification not found" message come from
| api/routes/releases.js. read-all is registered before {id}/read so the
| literal path is never captured by the numeric placeholder.
|--------------------------------------------------------------------------
*/

test('guests get 401 on every notification endpoint', function () {
    $this->getJson('/api/releases/notifications')->assertStatus(401);
    $this->putJson('/api/releases/notifications/1/read')->assertStatus(401);
    $this->putJson('/api/releases/notifications/read-all')->assertStatus(401);
});

test('list returns only the caller notifications, newest first, unread counted across all', function () {
    $user = User::factory()->create();
    $other = User::factory()->create();

    $old = ComicNotification::factory()->for($user)->create([
        'title' => 'old unread',
        'created_at' => now()->subDay(),
    ]);
    $new = ComicNotification::factory()->for($user)->read()->create([
        'title' => 'new read',
        'created_at' => now(),
    ]);
    ComicNotification::factory()->for($user)->create([
        'title' => 'unread two',
        'created_at' => now()->subHours(12),
    ]);
    ComicNotification::factory()->for($other)->create(['title' => 'not mine']);

    $response = $this->actingAs($user, 'sanctum')
        ->getJson('/api/releases/notifications')
        ->assertOk()
        ->assertJsonStructure(['notifications', 'unread']);

    $titles = collect($response->json('notifications'))->pluck('title')->all();
    expect($titles)->toBe(['new read', 'unread two', 'old unread']);
    expect($response->json('unread'))->toBe(2);

    $this->assertDatabaseHas('comic_notifications', ['id' => $old->id, 'read' => false]);
});

test('list caps at the newest 100 like Express but unread counts all unread', function () {
    $user = User::factory()->create();

    // 105 notifications, one minute apart, all unread: the page shows the
    // newest 100 while `unread` still counts all 105.
    for ($i = 1; $i <= 105; $i++) {
        ComicNotification::factory()->for($user)->create([
            'title' => "notif {$i}",
            'created_at' => now()->subMinutes($i),
        ]);
    }

    $response = $this->actingAs($user, 'sanctum')
        ->getJson('/api/releases/notifications')
        ->assertOk();

    expect($response->json('notifications'))->toHaveCount(100);
    expect($response->json('unread'))->toBe(105);
    expect($response->json('notifications.0.title'))->toBe('notif 1');
    expect($response->json('notifications.99.title'))->toBe('notif 100');
});

test('marking read flips only that notification and returns success true', function () {
    $user = User::factory()->create();
    $item = ComicNotification::factory()->for($user)->create();
    $other = ComicNotification::factory()->for($user)->create();

    $this->actingAs($user, 'sanctum')
        ->putJson("/api/releases/notifications/{$item->id}/read")
        ->assertOk()
        ->assertExactJson(['success' => true]);

    $this->assertDatabaseHas('comic_notifications', ['id' => $item->id, 'read' => true]);
    $this->assertDatabaseHas('comic_notifications', ['id' => $other->id, 'read' => false]);
});

test('marking another users notification read is 404 and leaves it unread', function () {
    $user = User::factory()->create();
    $other = User::factory()->create();
    $theirs = ComicNotification::factory()->for($other)->create();

    $this->actingAs($user, 'sanctum')
        ->putJson("/api/releases/notifications/{$theirs->id}/read")
        ->assertNotFound()
        ->assertExactJson(['error' => 'Notification not found']);

    $this->assertDatabaseHas('comic_notifications', ['id' => $theirs->id, 'read' => false]);
});

test('read-all marks every notification of the caller read', function () {
    $user = User::factory()->create();
    $mine = ComicNotification::factory()->count(3)->for($user)->create();

    $this->actingAs($user, 'sanctum')
        ->putJson('/api/releases/notifications/read-all')
        ->assertOk()
        ->assertExactJson(['success' => true]);

    foreach ($mine as $item) {
        $this->assertDatabaseHas('comic_notifications', ['id' => $item->id, 'read' => true]);
    }
});

test('read-all does not touch another users rows', function () {
    $user = User::factory()->create();
    $other = User::factory()->create();
    $theirs = ComicNotification::factory()->count(2)->for($other)->create();

    $this->actingAs($user, 'sanctum')
        ->putJson('/api/releases/notifications/read-all')
        ->assertOk();

    foreach ($theirs as $item) {
        $this->assertDatabaseHas('comic_notifications', ['id' => $item->id, 'read' => false]);
    }
});

test('read-all is registered before the {id}/read placeholder route', function () {
    Artisan::call('route:list', ['--path' => 'api/releases/notifications', '--json' => true]);
    $routes = json_decode(Artisan::output(), true);

    $uris = array_values(array_map(fn ($r) => $r['uri'], $routes));

    expect($uris)->toContain('api/releases/notifications/read-all');
    expect($uris)->toContain('api/releases/notifications/{id}/read');
    expect(array_search('api/releases/notifications/read-all', $uris))
        ->toBeLessThan(array_search('api/releases/notifications/{id}/read', $uris));
});

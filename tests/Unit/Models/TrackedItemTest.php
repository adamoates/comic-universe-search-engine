<?php

use App\Models\ComicNotification;
use App\Models\TrackedItem;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

it('runs the tracking migrations on sqlite', function () {
    expect(Schema::hasTable('tracked_items'))->toBeTrue();
    expect(Schema::hasTable('comic_notifications'))->toBeTrue();
});

it('exposes the tracked items relation on the user', function () {
    $user = User::factory()->create();

    $item = $user->trackedItems()->create([
        'comic_vine_id' => '4050-1234',
        'resource_type' => 'volume',
        'name' => 'Batman',
    ]);

    expect($item)->toBeInstanceOf(TrackedItem::class);
    expect($item->user_id)->toBe($user->id);
    expect($user->fresh()->trackedItems)->toHaveCount(1);
    expect($item->user->id)->toBe($user->id);
});

it('rejects a second tracked item with the same user, comic vine id and resource type', function () {
    $user = User::factory()->create();

    TrackedItem::factory()->for($user)->create([
        'comic_vine_id' => '4050-1234',
        'resource_type' => 'volume',
    ]);

    expect(fn () => TrackedItem::factory()->for($user)->create([
        'comic_vine_id' => '4050-1234',
        'resource_type' => 'volume',
    ]))->toThrow(UniqueConstraintViolationException::class);

    expect(TrackedItem::where('user_id', $user->id)->count())->toBe(1);
});

it('allows the same comic vine item to be tracked by different users', function () {
    $first = User::factory()->create();
    $second = User::factory()->create();

    TrackedItem::factory()->for($first)->create([
        'comic_vine_id' => '4050-1234',
        'resource_type' => 'volume',
    ]);

    $item = TrackedItem::factory()->for($second)->create([
        'comic_vine_id' => '4050-1234',
        'resource_type' => 'volume',
    ]);

    expect($item)->exists();
    expect(TrackedItem::where('comic_vine_id', '4050-1234')->count())->toBe(2);
});

it('cascades the delete of a user to tracked items and notifications', function () {
    $user = User::factory()->create();

    $item = TrackedItem::factory()->for($user)->create();
    $notification = ComicNotification::factory()->for($user)->create();

    $user->delete();

    expect(TrackedItem::find($item->id))->toBeNull();
    expect(ComicNotification::find($notification->id))->toBeNull();
});

it('serializes every field of the api contract', function () {
    $item = TrackedItem::factory()->create();

    expect(array_keys($item->toArray()))->toEqualCanonicalizing([
        'id',
        'user_id',
        'comic_vine_id',
        'resource_type',
        'name',
        'image',
        'publisher',
        'last_checked',
        'latest_known_issue_id',
        'created_at',
        'updated_at',
    ]);
});

it('exposes the volume, character and story arc factory states', function () {
    expect(TrackedItem::factory()->volume()->create()->resource_type)->toBe('volume');
    expect(TrackedItem::factory()->character()->create()->resource_type)->toBe('character');
    expect(TrackedItem::factory()->storyArc()->create()->resource_type)->toBe('story_arc');
});

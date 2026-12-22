<?php

use App\Models\ComicNotification;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

it('runs the notifications migration on sqlite', function () {
    expect(Schema::hasTable('comic_notifications'))->toBeTrue();
});

it('exposes the notifications relation on the user', function () {
    $user = User::factory()->create();

    $notification = $user->comicNotifications()->create([
        'type' => 'upcoming',
        'title' => 'Batman #123',
        'message' => 'Upcoming release on 2026-12-25 from "Batman"',
        'resource_type' => 'issue',
        'comic_vine_id' => '4000-5678',
        'release_date' => '2026-12-25',
    ]);

    expect($notification)->toBeInstanceOf(ComicNotification::class);
    expect($notification->user_id)->toBe($user->id);
    expect($user->fresh()->comicNotifications)->toHaveCount(1);
    expect($notification->user->id)->toBe($user->id);
});

it('scopes unread notifications to read = false', function () {
    $user = User::factory()->create();

    ComicNotification::factory()->for($user)->count(2)->create();
    $read = ComicNotification::factory()->for($user)->read()->create();

    expect(ComicNotification::count())->toBe(3);

    $unread = ComicNotification::unread()->get();

    expect($unread)->toHaveCount(2);
    expect($unread->pluck('id'))->not->toContain($read->id);
    expect($unread->every(fn (ComicNotification $n) => $n->read === false))->toBeTrue();
});

it('round-trips the image column as an array', function () {
    $image = [
        'small_url' => 'https://example.com/small.jpg',
        'medium_url' => 'https://example.com/medium.jpg',
    ];

    $notification = ComicNotification::factory()->create(['image' => $image]);

    expect($notification->fresh()->image)->toBe($image);
});

it('casts release_date to a date', function () {
    $notification = ComicNotification::factory()->create(['release_date' => '2026-12-25']);

    $fresh = $notification->fresh();

    expect($fresh->release_date)->toBeInstanceOf(CarbonInterface::class);
    expect($fresh->release_date->toDateString())->toBe('2026-12-25');
});

it('exposes the read, upcoming and released today factory states', function () {
    expect(ComicNotification::factory()->read()->create()->read)->toBeTrue();
    expect(ComicNotification::factory()->upcoming()->create()->type)->toBe('upcoming');
    expect(ComicNotification::factory()->releasedToday()->create()->type)->toBe('released_today');
});

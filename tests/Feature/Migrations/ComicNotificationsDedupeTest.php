<?php

use App\Models\ComicNotification;
use App\Models\User;
use Illuminate\Database\QueryException;

/*
||--------------------------------------------------------------------------
|| F1: comic_notifications.type string and dedupe index
||--------------------------------------------------------------------------
||
|| The migration 2026_12_23_000000_relax_comic_notifications_type turns
|| type from enum(released_today, upcoming) into string(32), so new types
|| like new_this_week need no further migration, and adds the unique index
|| comic_notifications_dedupe_unique on
|| (user_id, type, resource_type, comic_vine_id).
||
*/

it('inserts a new_this_week notification', function () {
    $user = User::factory()->create();

    $notification = ComicNotification::create([
        'user_id' => $user->id,
        'type' => 'new_this_week',
        'title' => 'Batman #12',
        'message' => 'New this week from "Batman"',
        'resource_type' => 'issue',
        'comic_vine_id' => '31100',
        'release_date' => '2026-12-23',
        'image' => null,
    ]);

    expect($notification->exists)->toBeTrue()
        ->and($notification->type)->toBe('new_this_week');
});

it('rejects a duplicate row', function () {
    $user = User::factory()->create();
    $other = User::factory()->create();

    $attributes = [
        'title' => 'Batman #12',
        'message' => 'New this week from "Batman"',
        'resource_type' => 'issue',
        'comic_vine_id' => '31100',
        'release_date' => '2026-12-23',
        'image' => null,
    ];

    ComicNotification::create($attributes + [
        'user_id' => $user->id,
        'type' => 'new_this_week',
    ]);

    // The same (user_id, type, resource_type, comic_vine_id) twice is
    // rejected by the unique index.
    expect(fn () => ComicNotification::create($attributes + [
        'user_id' => $user->id,
        'type' => 'new_this_week',
    ]))->toThrow(QueryException::class);

    // The same issue for another user is fine.
    $otherUser = ComicNotification::create($attributes + [
        'user_id' => $other->id,
        'type' => 'new_this_week',
    ]);
    expect($otherUser->exists)->toBeTrue();

    // The same user and issue with a different type is fine.
    $otherType = ComicNotification::create($attributes + [
        'user_id' => $user->id,
        'type' => 'upcoming',
    ]);
    expect($otherType->exists)->toBeTrue();
});

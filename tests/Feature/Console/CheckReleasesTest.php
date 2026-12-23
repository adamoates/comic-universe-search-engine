<?php

use App\Models\ComicNotification;
use App\Models\TrackedItem;
use App\Models\User;
use App\Services\ReleaseCheckerService;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Http;

/*
||--------------------------------------------------------------------------
|| releases:check command
||--------------------------------------------------------------------------
||
|| The scheduled entry point from T11: "Created {n} notification(s)." on
|| stdout with exit 0, --user scoping to a single user, an error line and
|| exit 1 for an unknown user, and the dailyAt('08:00')
|| withoutOverlapping() schedule entry the ticket pins.
||
*/

it('checks every user and exits zero', function () {
    $this->mock(ReleaseCheckerService::class, function ($mock) {
        $mock->shouldReceive('checkAllUsers')->once()->andReturn(3);
    });

    $this->artisan('releases:check')
        ->expectsOutput('Created 3 notification(s).')
        ->assertExitCode(0);
});

it('checks only the given user with --user', function () {
    $user = User::factory()->create();

    $seen = null;

    $this->mock(ReleaseCheckerService::class, function ($mock) use (&$seen) {
        $mock->shouldReceive('checkAllUsers')->never();
        $mock->shouldReceive('checkForUser')->once()->andReturnUsing(function ($u) use (&$seen) {
            $seen = $u;

            return collect([new ComicNotification, new ComicNotification]);
        });
    });

    $this->artisan('releases:check', ['--user' => $user->id])
        ->expectsOutput('Created 2 notification(s).')
        ->assertExitCode(0);

    expect($seen)->not->toBeNull();
    expect($seen->id)->toBe($user->id);
});

it('exits one for an unknown --user', function () {
    $this->mock(ReleaseCheckerService::class, function ($mock) {
        $mock->shouldReceive('checkForUser')->never();
        $mock->shouldReceive('checkAllUsers')->never();
    });

    $this->artisan('releases:check', ['--user' => 99999])
        ->expectsOutput('User 99999 not found.')
        ->assertExitCode(1);
});

it('schedules the check daily at 08:00 without overlapping', function () {
    // Booting the console kernel loads routes/console.php, where the
    // schedule is defined.
    $this->artisan('schedule:list');

    $event = collect(app(Schedule::class)->events())
        ->first(fn ($e) => str_contains($e->command, 'releases:check'));

    expect($event)->not->toBeNull()
        ->and($event->expression)->toBe('0 8 * * *')
        ->and($event->withoutOverlapping)->toBeTrue();
});

it('counts both kinds of notification', function () {
    config(['comic_vine.api_key' => 'test-key']);
    $this->travelTo('2026-12-23 12:00:00');
    $user = User::factory()->create();
    TrackedItem::factory()->volume()->create([
        'user_id' => $user->id, 'comic_vine_id' => '100', 'name' => 'Batman',
    ]);
    $detail = fn (int $id, string $date) => [
        'id' => $id, 'name' => null, 'issue_number' => (string) $id, 'store_date' => $date,
        'cover_date' => $date, 'volume' => ['id' => 100, 'name' => 'Batman'], 'image' => null, 'deck' => null,
    ];
    Http::fake([
        'comicvine.gamespot.com/api/volume/4050-*' => Http::response([
            'results' => ['issues' => [['id' => 1], ['id' => 2]]],
        ]),
        'comicvine.gamespot.com/api/issue/4000-1*' => Http::response(['results' => $detail(1, '2026-12-21')]),
        'comicvine.gamespot.com/api/issue/4000-2*' => Http::response(['results' => $detail(2, '2026-12-30')]),
    ]);

    $this->artisan('releases:check')
        ->expectsOutput('Created 2 notification(s).')
        ->assertExitCode(0);

    expect(ComicNotification::orderBy('comic_vine_id')->pluck('type')->all())
        ->toBe(['new_this_week', 'upcoming']);
});

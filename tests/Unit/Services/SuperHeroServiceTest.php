<?php

use App\Exceptions\UpstreamApiException;
use App\Services\SuperHeroService;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

uses(TestCase::class);

const T6_ALL_URL = 'https://akabab.github.io/superhero-api/api/all.json';

function t6Heroes(): array
{
    return [
        [
            'id' => 620,
            'name' => 'Spider-Man',
            'powerstats' => ['intelligence' => 90],
            'appearance' => ['gender' => 'Male'],
            'biography' => ['fullName' => 'Peter Parker'],
            'connections' => ['groupAffiliation' => 'Avengers'],
            'images' => ['md' => 'https://example.test/spidey.jpg'],
        ],
        [
            'id' => 70,
            'name' => 'Batman',
            'powerstats' => ['intelligence' => 100],
            'appearance' => ['gender' => 'Male'],
            'biography' => ['fullName' => 'Bruce Wayne'],
            'connections' => ['groupAffiliation' => 'Justice League'],
            'images' => ['md' => 'https://example.test/batman.jpg'],
        ],
    ];
}

beforeEach(function () {
    Cache::flush();
});

it('matches on the hero name case-insensitively by substring', function () {
    Http::fake([T6_ALL_URL => Http::response(t6Heroes())]);

    $hero = (new SuperHeroService)->enrich('spider');

    expect($hero)->toBe([
        'id' => 620,
        'name' => 'Spider-Man',
        'powerstats' => ['intelligence' => 90],
        'appearance' => ['gender' => 'Male'],
        'biography' => ['fullName' => 'Peter Parker'],
        'connections' => ['groupAffiliation' => 'Avengers'],
        'image' => ['md' => 'https://example.test/spidey.jpg'],
    ]);
});

it('matches on biography.fullName', function () {
    Http::fake([T6_ALL_URL => Http::response(t6Heroes())]);

    expect((new SuperHeroService)->enrich('BRUCE wayne')['name'])->toBe('Batman');
});

it('returns null when nothing matches', function () {
    Http::fake([T6_ALL_URL => Http::response(t6Heroes())]);

    expect((new SuperHeroService)->enrich('Nobody Here'))->toBeNull();
});

it('fetches all.json once for two enrich calls and sends the user agent', function () {
    Http::fake([T6_ALL_URL => Http::response(t6Heroes())]);

    $service = new SuperHeroService;
    $service->enrich('spider');
    $service->enrich('batman');

    Http::assertSentCount(1);
    Http::assertSent(fn ($request) => $request->header('User-Agent') === ['ComicUniverseSearchEngine']);
});

it('throws a public upstream error when all.json fails', function () {
    Http::fake([T6_ALL_URL => Http::response('', 500)]);

    (new SuperHeroService)->enrich('spider');
})->throws(UpstreamApiException::class, 'Failed to fetch SuperHero data');

it('does not leak connection error details', function () {
    Http::fake([T6_ALL_URL => fn () => throw new ConnectionException('cURL error 28 for https://x.test/?key=SECRET')]);

    try {
        (new SuperHeroService)->enrich('spider');
    } catch (UpstreamApiException $e) {
        expect($e->getMessage())->toBe('Failed to fetch SuperHero data')
            ->and((string) $e->getPrevious()?->getMessage())->not->toContain('SECRET');

        return;
    }

    $this->fail('Expected UpstreamApiException');
});

function t6Batmen(): array
{
    return [
        ['id' => 69, 'name' => 'Batman', 'powerstats' => ['intelligence' => 81], 'biography' => ['fullName' => 'Terry McGinnis']],
        ['id' => 70, 'name' => 'Batman', 'powerstats' => ['intelligence' => 100], 'biography' => ['fullName' => 'Bruce Wayne']],
        ['id' => 71, 'name' => 'Batman II', 'powerstats' => ['intelligence' => 88], 'biography' => ['fullName' => 'Dick Grayson']],
        ['id' => 72, 'name' => 'Batgirl', 'powerstats' => ['intelligence' => 75], 'biography' => ['fullName' => 'Barbara Gordon']],
    ];
}

it('prefers the hero whose full name matches the real name hint', function () {
    Http::fake([T6_ALL_URL => Http::response(t6Batmen())]);

    expect((new SuperHeroService)->enrich('Batman', 'Bruce Thomas Wayne')['id'])->toBe(70);
});

it('prefers an exact name match over a longer name that contains it', function () {
    Http::fake([T6_ALL_URL => Http::response(array_reverse(t6Batmen()))]);

    // Batman II comes first in this order, but "Batman" is an exact match.
    expect((new SuperHeroService)->enrich('batman')['name'])->toBe('Batman');
});

it('keeps the first match when the real name hint matches nobody', function () {
    Http::fake([T6_ALL_URL => Http::response(t6Batmen())]);

    expect((new SuperHeroService)->enrich('Batman', 'Someone Else')['id'])->toBe(69);
});

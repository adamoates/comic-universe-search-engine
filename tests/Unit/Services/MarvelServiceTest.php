<?php

use App\Exceptions\UpstreamApiException;
use App\Exceptions\UpstreamNotConfiguredException;
use App\Services\MarvelService;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

uses(TestCase::class);

beforeEach(function () {
    config()->set('services.marvel.public_key', 'pub-key');
    config()->set('services.marvel.private_key', 'priv-key');
});

function t5MarvelService(): MarvelService
{
    return new MarvelService;
}

function t5MarvelCharacterFixture(array $overrides = []): array
{
    return array_merge([
        'id' => 1011334,
        'name' => 'Spider-Man',
        'description' => 'Bitten by a radioactive spider.',
        'thumbnail' => [
            'path' => 'http://i.annihil.us/u/prod/marvel/i/mg/9/20/526548a343e4b',
            'extension' => 'jpg',
        ],
    ], $overrides);
}

function t5MarvelComicFixture(array $overrides = []): array
{
    return array_merge([
        'id' => 82967,
        'title' => 'Daredevil: End of Days (2012) #1',
        'description' => 'The final chapter.',
        'issueNumber' => 1,
        'pageCount' => 32,
        'thumbnail' => [
            'path' => 'http://i.annihil.us/u/prod/marvel/i/mg/6/70/5261a4d5a0f5a',
            'extension' => 'jpg',
        ],
        'prices' => [
            ['type' => 'printPrice', 'price' => 3.99],
            ['type' => 'digitalPurchasePrice', 'price' => 2.99],
        ],
        'dates' => [
            ['type' => 'onsaleDate', 'date' => '2026-12-01T00:00:00-05:00'],
            ['type' => 'focDate', 'date' => '2026-11-25T00:00:00-05:00'],
        ],
        'creators' => [
            'items' => [
                ['name' => 'Brian Michael Bendis', 'role' => 'writer'],
                ['name' => 'Alex Maleev', 'role' => 'penciler'],
            ],
        ],
    ], $overrides);
}

function t5SearchResponse(array $results, int $total): array
{
    return ['data' => ['results' => $results, 'total' => $total]];
}

it('signs every request with ts, apikey and the md5 hash of ts+private+public', function () {
    $this->travelTo(new DateTimeImmutable('2026-12-22 12:00:00 UTC'));

    Http::fake(['gateway.marvel.com/*' => Http::response(t5SearchResponse([], 0))]);

    t5MarvelService()->search('spider', 'character', 1);

    $ts = (string) now()->getTimestampMs();

    Http::assertSent(function ($request) use ($ts) {
        $query = $request->data();

        return str_starts_with($request->url(), 'https://gateway.marvel.com/v1/public/characters')
            && $query['ts'] === $ts
            && $query['apikey'] === 'pub-key'
            && $query['hash'] === md5($ts.'priv-key'.'pub-key')
            && $query['nameStartsWith'] === 'spider'
            && $query['limit'] === 20
            && $query['offset'] === 0
            && $request->header('User-Agent')[0] === 'ComicUniverseSearchEngine';
    });
});

it('normalizes a character exactly like the express service', function () {
    Http::fake([
        'gateway.marvel.com/v1/public/characters/1011334*' => Http::response([
            'data' => ['results' => [t5MarvelCharacterFixture()], 'total' => 1],
        ]),
    ]);

    expect(t5MarvelService()->character(1011334))->toBe([
        'id' => 1011334,
        'name' => 'Spider-Man',
        'deck' => 'Bitten by a radioactive spider.',
        'image' => [
            'small_url' => 'https://i.annihil.us/u/prod/marvel/i/mg/9/20/526548a343e4b/portrait_uncanny.jpg',
            'medium_url' => 'https://i.annihil.us/u/prod/marvel/i/mg/9/20/526548a343e4b/detail.jpg',
            'super_url' => 'https://i.annihil.us/u/prod/marvel/i/mg/9/20/526548a343e4b.jpg',
        ],
        'publisher' => ['name' => 'Marvel'],
        'source' => 'marvel',
    ]);
});

it('normalizes a character without a thumbnail or description', function () {
    Http::fake([
        'gateway.marvel.com/v1/public/characters/*' => Http::response([
            'data' => ['results' => [t5MarvelCharacterFixture([
                'description' => '',
                'thumbnail' => null,
            ])], 'total' => 1],
        ]),
    ]);

    $character = t5MarvelService()->character(1);

    expect($character['deck'])->toBeNull();
    expect($character['image'])->toBeNull();
});

it('normalizes a comic with cover price, page count, credits and store date', function () {
    Http::fake([
        'gateway.marvel.com/v1/public/comics/82967*' => Http::response([
            'data' => ['results' => [t5MarvelComicFixture()], 'total' => 1],
        ]),
    ]);

    expect(t5MarvelService()->comic(82967))->toBe([
        'id' => 82967,
        'name' => 'Daredevil: End of Days (2012) #1',
        'issue_number' => 1,
        'deck' => 'The final chapter.',
        'image' => [
            'small_url' => 'https://i.annihil.us/u/prod/marvel/i/mg/6/70/5261a4d5a0f5a/portrait_uncanny.jpg',
            'medium_url' => 'https://i.annihil.us/u/prod/marvel/i/mg/6/70/5261a4d5a0f5a/detail.jpg',
            'super_url' => 'https://i.annihil.us/u/prod/marvel/i/mg/6/70/5261a4d5a0f5a.jpg',
        ],
        'cover_price' => '$3.99',
        'page_count' => 32,
        'person_credits' => [
            ['name' => 'Brian Michael Bendis', 'role' => 'writer'],
            ['name' => 'Alex Maleev', 'role' => 'penciler'],
        ],
        'store_date' => '2026-12-01',
        'publisher' => ['name' => 'Marvel'],
        'source' => 'marvel',
    ]);
});

it('returns null cover price and store date when the comic has none', function () {
    Http::fake([
        'gateway.marvel.com/v1/public/comics/*' => Http::response([
            'data' => ['results' => [t5MarvelComicFixture([
                'prices' => [['type' => 'digitalPurchasePrice', 'price' => 2.99]],
                'dates' => [],
                'issueNumber' => null,
                'pageCount' => 0,
                'creators' => [],
            ])], 'total' => 1],
        ]),
    ]);

    $comic = t5MarvelService()->comic(1);

    expect($comic['cover_price'])->toBeNull()
        ->and($comic['store_date'])->toBeNull()
        ->and($comic['issue_number'])->toBeNull()
        ->and($comic['page_count'])->toBeNull()
        ->and($comic['person_credits'])->toBe([]);
});

it('returns null for an unknown character or comic id', function () {
    Http::fake([
        'gateway.marvel.com/v1/public/characters/*' => Http::response(['data' => ['results' => [], 'total' => 0]]),
        'gateway.marvel.com/v1/public/comics/*' => Http::response(['data' => ['results' => [], 'total' => 0]]),
    ]);

    expect(t5MarvelService()->character(999999))->toBeNull();
    expect(t5MarvelService()->comic(999999))->toBeNull();
});

it('searches characters, comics and series with the express response shape', function () {
    Http::fake([
        'gateway.marvel.com/v1/public/characters*' => Http::response(t5SearchResponse([t5MarvelCharacterFixture()], 1)),
        'gateway.marvel.com/v1/public/comics*' => Http::response(t5SearchResponse([t5MarvelComicFixture()], 1)),
        'gateway.marvel.com/v1/public/series*' => Http::response(t5SearchResponse([[
            'id' => 1234,
            'title' => 'Daredevil',
            'description' => 'The man without fear.',
            'thumbnail' => null,
        ]], 1)),
    ]);

    $result = t5MarvelService()->search('spider', 'character', 2);

    expect($result['total'])->toBe(1)
        ->and($result['page'])->toBe(2)
        ->and($result['limit'])->toBe(20)
        ->and($result['results'])->toHaveCount(1);

    Http::assertSent(fn ($request) => str_starts_with($request->url(), 'https://gateway.marvel.com/v1/public/characters')
        && $request->data()['offset'] === 20);

    $comicResult = t5MarvelService()->search('daredevil', 'comic', 1);
    Http::assertSent(fn ($request) => str_starts_with($request->url(), 'https://gateway.marvel.com/v1/public/comics')
        && $request->data()['titleStartsWith'] === 'daredevil');
    expect($comicResult['results'][0]['name'])->toBe('Daredevil: End of Days (2012) #1');

    $seriesResult = t5MarvelService()->search('daredevil', 'series', 1);
    Http::assertSent(fn ($request) => str_starts_with($request->url(), 'https://gateway.marvel.com/v1/public/series')
        && $request->data()['titleStartsWith'] === 'daredevil');
    expect($seriesResult['results'][0])->toBe([
        'id' => 1234,
        'name' => 'Daredevil',
        'deck' => 'The man without fear.',
        'image' => null,
        'publisher' => ['name' => 'Marvel'],
        'source' => 'marvel',
    ]);
});

it('normalizes series results like the express series mapper', function () {
    Http::fake([
        'gateway.marvel.com/*' => Http::response(t5SearchResponse([[
            'id' => 1234,
            'title' => 'Daredevil',
            'description' => '',
            'thumbnail' => null,
        ]], 1)),
    ]);

    expect(t5MarvelService()->search('daredevil', 'series', 1)['results'][0])->toBe([
        'id' => 1234,
        'name' => 'Daredevil',
        'deck' => null,
        'image' => null,
        'publisher' => ['name' => 'Marvel'],
        'source' => 'marvel',
    ]);
});

it('reports isConfigured correctly', function () {
    expect(t5MarvelService()->isConfigured())->toBeTrue();

    config()->set('services.marvel.private_key', null);
    expect(t5MarvelService()->isConfigured())->toBeFalse();

    config()->set('services.marvel.private_key', 'priv-key');
    config()->set('services.marvel.public_key', '');
    expect(t5MarvelService()->isConfigured())->toBeFalse();
});

it('throws the 503 exception with the express message when keys are missing', function () {
    config()->set('services.marvel.public_key', null);
    config()->set('services.marvel.private_key', null);

    $service = t5MarvelService();

    expect(fn () => $service->search('spider', 'character', 1))
        ->toThrow(UpstreamNotConfiguredException::class, 'Marvel API keys not configured');
    expect(fn () => $service->character(1))
        ->toThrow(UpstreamNotConfiguredException::class, 'Marvel API keys not configured');
    expect(fn () => $service->comic(1))
        ->toThrow(UpstreamNotConfiguredException::class, 'Marvel API keys not configured');
});

it('throws a 502 upstream exception when marvel fails', function () {
    Http::fake(['gateway.marvel.com/*' => Http::response('server error', 500)]);

    expect(fn () => t5MarvelService()->search('spider', 'character', 1))
        ->toThrow(UpstreamApiException::class, 'Failed to fetch from Marvel API');

    expect(fn () => t5MarvelService()->character(1))
        ->toThrow(UpstreamApiException::class, 'Failed to fetch Marvel character');

    expect(fn () => t5MarvelService()->comic(1))
        ->toThrow(UpstreamApiException::class, 'Failed to fetch Marvel comic');
});

it('serves the same search twice from cache with a single request', function () {
    Http::fake(['gateway.marvel.com/*' => Http::response(t5SearchResponse([t5MarvelCharacterFixture()], 1))]);

    $service = t5MarvelService();
    $first = $service->search('spider', 'character', 1);
    $second = $service->search('spider', 'character', 1);

    expect($second)->toBe($first);
    Http::assertSentCount(1);
});

it('does not share cache between different searches', function () {
    Http::fake(['gateway.marvel.com/*' => Http::response(t5SearchResponse([], 0))]);

    $service = t5MarvelService();
    $service->search('spider', 'character', 1);
    $service->search('spider', 'character', 2);
    $service->search('spiderman', 'character', 1);
    $service->search('spider', 'comic', 1);

    Http::assertSentCount(4);
});

it('turns a marvel timeout into an upstream exception, not a crash', function () {
    Http::fake(fn () => throw new ConnectionException('timed out'));

    expect(fn () => app(MarvelService::class)->search('spider', 'character', 1))
        ->toThrow(UpstreamApiException::class, 'Failed to fetch from Marvel API');
});

it('returns null for an id marvel answers with 404', function () {
    Http::fake(['*' => Http::response(['code' => 404, 'status' => "We couldn't find that character"], 404)]);

    expect(app(MarvelService::class)->character(999999))->toBeNull();
});

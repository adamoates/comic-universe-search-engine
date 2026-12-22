<?php

use App\Exceptions\UpstreamApiException;
use App\Exceptions\UpstreamNotConfiguredException;
use App\Services\ComicVineService;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/*
|--------------------------------------------------------------------------
| ComicVineService
|--------------------------------------------------------------------------
|
| Ports the Comic Vine calls from api/routes/index.js and
| api/services/releaseChecker.js: same paths, same field lists, same
| search behaviour (including the /story_arcs/ detour), plus caching.
|
*/

uses(TestCase::class);

beforeEach(function () {
    config(['comic_vine.api_key' => 'test-key']);
});

function cvQuery(Request $request): array
{
    $query = [];
    parse_str(parse_url($request->url(), PHP_URL_QUERY) ?? '', $query);

    return $query;
}

it('sends the search request for page two and returns the four keys', function () {
    Http::fake([
        'comicvine.gamespot.com/api/search/*' => Http::response([
            'results' => [['id' => 3], ['id' => 4]],
            'number_of_total_results' => 57,
        ]),
    ]);

    $result = app(ComicVineService::class)->search('batman', 'character', 2);

    expect(array_keys($result))->toBe(['results', 'total', 'page', 'limit']);
    expect($result)->toMatchArray([
        'results' => [['id' => 3], ['id' => 4]],
        'total' => 57,
        'page' => 2,
        'limit' => 20,
    ]);

    Http::assertSent(function ($request) {
        return str_starts_with($request->url(), 'https://comicvine.gamespot.com/api/search/?')
            && cvQuery($request) === [
                'query' => 'batman',
                'resources' => 'character',
                'limit' => '20',
                'offset' => '20',
                'format' => 'json',
                'api_key' => 'test-key',
            ];
    });
});

it('routes story arc searches to the story arcs endpoint with a name filter', function () {
    Http::fake([
        'comicvine.gamespot.com/api/story_arcs/*' => Http::response([
            'results' => [],
            'number_of_total_results' => 0,
        ]),
    ]);

    $result = app(ComicVineService::class)->search('batman', 'story_arc', 1);

    expect($result['results'])->toBe([]);
    expect($result['total'])->toBe(0);

    Http::assertSentCount(1);
    Http::assertSent(function ($request) {
        return str_contains($request->url(), '/api/story_arcs/')
            && (cvQuery($request)['filter'] ?? null) === 'name:batman';
    });
    Http::assertNotSent(fn ($request) => str_contains($request->url(), '/api/search/'));
});

it('serves a repeated search from cache', function () {
    Http::fake([
        'comicvine.gamespot.com/api/search/*' => Http::response([
            'results' => [['id' => 1]],
            'number_of_total_results' => 1,
        ]),
    ]);

    $service = app(ComicVineService::class);
    $first = $service->search('batman', 'character', 1);
    $second = $service->search('batman', 'character', 1);

    expect($second)->toBe($first);
    Http::assertSentCount(1);
});

it('throws the public upstream exception when comic vine answers with an error', function () {
    Http::fake([
        'comicvine.gamespot.com/api/*' => Http::response('Server error', 500),
    ]);

    expect(fn () => app(ComicVineService::class)->search('batman', 'character', 1))
        ->toThrow(UpstreamApiException::class, 'Failed to fetch from Comic Vine');
});

it('wraps connection timeouts as upstream failures', function () {
    Http::fake(function () {
        throw new ConnectionException('cURL error 28: Operation timed out after 10001 milliseconds');
    });

    expect(fn () => app(ComicVineService::class)->search('batman', 'character', 1))
        ->toThrow(UpstreamApiException::class, 'Failed to fetch from Comic Vine');
});

it('throws when the api key is not configured', function () {
    config(['comic_vine.api_key' => '']);

    expect(fn () => app(ComicVineService::class)->search('batman', 'character', 1))
        ->toThrow(UpstreamNotConfiguredException::class);

    Http::assertNothingSent();
});

it('sends the user agent header on every upstream request', function () {
    Http::fake([
        'comicvine.gamespot.com/api/*' => Http::response([
            'results' => ['id' => 9],
            'number_of_total_results' => 1,
        ]),
    ]);

    $service = app(ComicVineService::class);
    $service->search('batman', 'character', 1);
    $service->character(1);
    $service->issue(1);
    $service->volumeIssues(1);
    $service->characterIssues(1);
    $service->storyArcIssues(1);
    $service->issueDetail(1);

    Http::assertSentCount(7);

    foreach (Http::recorded() as [$request, $response]) {
        expect($request->hasHeader('User-Agent', 'ComicUniverseSearchEngine'))->toBeTrue();
    }
});

it('hits the documented comic vine paths', function () {
    Http::fake([
        'comicvine.gamespot.com/api/*' => Http::response(['results' => ['id' => 9]]),
    ]);

    $service = app(ComicVineService::class);
    $service->character(42);
    $service->issue(7);
    $service->volumeIssues(100);
    $service->characterIssues(5);
    $service->storyArcIssues(3);
    $service->issueDetail(7);

    $paths = array_map(
        fn ($entry) => parse_url($entry[0]->url(), PHP_URL_PATH),
        Http::recorded()->all(),
    );

    expect($paths)->toBe([
        '/api/character/4005-42/',
        '/api/issue/4000-7/',
        '/api/volume/4050-100/',
        '/api/character/4005-5/',
        '/api/story_arc/4045-3/',
        '/api/issue/4000-7/',
    ]);
});

it('sends the field lists from the express reference', function () {
    Http::fake([
        'comicvine.gamespot.com/api/*' => Http::response(['results' => ['id' => 9]]),
    ]);

    $service = app(ComicVineService::class);
    $service->character(42);
    $service->issue(7);
    $service->volumeIssues(100);
    $service->characterIssues(5);
    $service->storyArcIssues(3);
    $service->issueDetail(7);

    $fieldLists = array_map(
        fn ($entry) => cvQuery($entry[0])['field_list'] ?? null,
        Http::recorded()->all(),
    );

    expect($fieldLists)->toBe([
        'name,real_name,aliases,deck,description,image,publisher,first_appeared_in_issue,powers,teams,origin,gender,birth',
        'name,issue_number,store_date,cover_date,deck,description,image,volume,person_credits,cover_price,page_count',
        'issues,name,id',
        'issue_credits,name,id',
        'issues,name,id',
        'id,name,issue_number,store_date,cover_date,volume,image,deck,description',
    ]);
});

it('returns the results object for detail and issue-list calls', function () {
    Http::fake([
        'comicvine.gamespot.com/api/*' => Http::response([
            'results' => ['id' => 9, 'name' => 'Thing'],
        ]),
    ]);

    $service = app(ComicVineService::class);

    expect($service->character(1))->toBe(['id' => 9, 'name' => 'Thing']);
    expect($service->issue(1))->toBe(['id' => 9, 'name' => 'Thing']);
    expect($service->volumeIssues(1))->toBe(['id' => 9, 'name' => 'Thing']);
    expect($service->characterIssues(1))->toBe(['id' => 9, 'name' => 'Thing']);
    expect($service->storyArcIssues(1))->toBe(['id' => 9, 'name' => 'Thing']);
    expect($service->issueDetail(1))->toBe(['id' => 9, 'name' => 'Thing']);
});

it('uses the express error messages for character and issue detail failures', function (string $method, string $message) {
    Http::fake(['*' => Http::response([], 500)]);

    expect(fn () => app(ComicVineService::class)->{$method}(1699))
        ->toThrow(UpstreamApiException::class, $message);
})->with([
    'character' => ['character', 'Failed to fetch character'],
    'issue' => ['issue', 'Failed to fetch issue'],
]);

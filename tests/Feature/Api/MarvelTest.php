<?php

use App\Exceptions\UpstreamApiException;
use App\Services\MarvelService;

/*
||--------------------------------------------------------------------------
|| Marvel endpoints (T8)
||
|| GET /api/marvel/search, GET /api/marvel/characters/{id},
|| GET /api/marvel/comics/{id}.
|| Messages come from api/routes/marvel.js. MarvelService is mocked except
|| in the 503 tests, which run the real service with the keys unset.
||--------------------------------------------------------------------------
*/

test('marvel search requires a query', function () {
    $this->mock(MarvelService::class);

    $this->getJson('/api/marvel/search')
        ->assertStatus(422)
        ->assertExactJson(['error' => 'query is required', 'errors' => ['query' => ['query is required']]]);
});

test('marvel search rejects an empty or whitespace-only query', function () {
    $this->mock(MarvelService::class);

    $this->getJson('/api/marvel/search?query=%20%20')
        ->assertStatus(422)
        ->assertJsonPath('error', 'query is required');
});

test('marvel search rejects a query longer than 200 characters', function () {
    $this->mock(MarvelService::class);

    $this->getJson('/api/marvel/search?query='.str_repeat('a', 201))
        ->assertStatus(422)
        ->assertJsonPath('error', 'query is too long (max 200 chars)');
});

test('marvel search rejects an unknown type', function () {
    $this->mock(MarvelService::class);

    $this->getJson('/api/marvel/search?query=batman&type=weapon')
        ->assertStatus(422)
        ->assertJsonPath('error', 'Invalid type. Allowed: character, comic, series');
});

test('marvel search rejects a non-positive or non-integer page', function (string $page) {
    $this->mock(MarvelService::class);

    $this->getJson("/api/marvel/search?query=batman&page={$page}")
        ->assertStatus(422)
        ->assertJsonPath('error', 'page must be a positive integer');
})->with(['0', '-1', 'abc', '1.5']);

test('marvel search returns the service payload unchanged', function () {
    $payload = [
        'results' => [['id' => 1011334, 'name' => 'Spider-Man', 'source' => 'marvel']],
        'total' => 42,
        'page' => 2,
        'limit' => 20,
    ];

    $this->mock(MarvelService::class)
        ->shouldReceive('search')
        ->once()
        ->with('batman', 'comic', 2)
        ->andReturn($payload);

    $this->getJson('/api/marvel/search?query=batman&type=comic&page=2')
        ->assertOk()
        ->assertExactJson($payload);
});

test('marvel search trims the query and defaults type and page', function () {
    $this->mock(MarvelService::class)
        ->shouldReceive('search')
        ->once()
        ->with('batman', 'character', 1)
        ->andReturn(['results' => [], 'total' => 0, 'page' => 1, 'limit' => 20]);

    $this->getJson('/api/marvel/search?query=%20%20batman%20%20')
        ->assertOk()
        ->assertJsonPath('page', 1)
        ->assertJsonPath('limit', 20);
});

test('marvel search renders 503 when the api keys are unset', function () {
    config()->set('services.marvel.public_key', null);
    config()->set('services.marvel.private_key', null);

    $this->getJson('/api/marvel/search?query=batman')
        ->assertStatus(503)
        ->assertExactJson(['error' => 'Marvel API keys not configured']);
});

test('marvel character renders 503 when the api keys are unset', function () {
    config()->set('services.marvel.public_key', null);
    config()->set('services.marvel.private_key', null);

    $this->getJson('/api/marvel/characters/1011334')
        ->assertStatus(503)
        ->assertExactJson(['error' => 'Marvel API keys not configured']);
});

test('marvel comic renders 503 when the api keys are unset', function () {
    config()->set('services.marvel.public_key', null);
    config()->set('services.marvel.private_key', null);

    $this->getJson('/api/marvel/comics/1011334')
        ->assertStatus(503)
        ->assertExactJson(['error' => 'Marvel API keys not configured']);
});

test('marvel character passes the service result through', function () {
    $character = [
        'id' => 1011334,
        'name' => 'Spider-Man',
        'deck' => null,
        'image' => ['small_url' => 'https://example.com/small.jpg', 'medium_url' => 'https://example.com/large.jpg'],
        'publisher' => ['name' => 'Marvel'],
        'source' => 'marvel',
    ];

    $this->mock(MarvelService::class)
        ->shouldReceive('character')
        ->once()
        ->with(1011334)
        ->andReturn($character);

    $this->getJson('/api/marvel/characters/1011334')
        ->assertOk()
        ->assertExactJson($character);
});

test('marvel character renders 404 when the service finds nothing', function () {
    $this->mock(MarvelService::class)
        ->shouldReceive('character')
        ->once()
        ->with(999999999)
        ->andReturn(null);

    $this->getJson('/api/marvel/characters/999999999')
        ->assertNotFound()
        ->assertExactJson(['error' => 'Character not found']);
});

test('marvel character renders 502 with the express message on upstream failure', function () {
    $this->mock(MarvelService::class)
        ->shouldReceive('character')
        ->andThrow(new UpstreamApiException('Failed to fetch Marvel character'));

    $this->getJson('/api/marvel/characters/1011334')
        ->assertStatus(502)
        ->assertExactJson(['error' => 'Failed to fetch Marvel character']);
});

test('marvel comic passes the service result through', function () {
    $comic = [
        'id' => 1011334,
        'name' => 'Spider-Man',
        'issue_number' => '1',
        'store_date' => '2026-12-22',
        'publisher' => ['name' => 'Marvel'],
        'source' => 'marvel',
    ];

    $this->mock(MarvelService::class)
        ->shouldReceive('comic')
        ->once()
        ->with(1011334)
        ->andReturn($comic);

    $this->getJson('/api/marvel/comics/1011334')
        ->assertOk()
        ->assertExactJson($comic);
});

test('marvel comic renders 404 when the service finds nothing', function () {
    $this->mock(MarvelService::class)
        ->shouldReceive('comic')
        ->once()
        ->with(999999999)
        ->andReturn(null);

    $this->getJson('/api/marvel/comics/999999999')
        ->assertNotFound()
        ->assertExactJson(['error' => 'Comic not found']);
});

test('marvel comic renders 502 with the express message on upstream failure', function () {
    $this->mock(MarvelService::class)
        ->shouldReceive('comic')
        ->andThrow(new UpstreamApiException('Failed to fetch Marvel comic'));

    $this->getJson('/api/marvel/comics/1011334')
        ->assertStatus(502)
        ->assertExactJson(['error' => 'Failed to fetch Marvel comic']);
});

test('marvel non-numeric ids do not match the routes', function (string $path) {
    $this->mock(MarvelService::class);

    // The [0-9]+ route constraint rejects the id before any controller runs;
    // the shared API 404 handler renders the route-miss message.
    $this->getJson($path)
        ->assertNotFound()
        ->assertJsonStructure(['error']);
})->with(['/api/marvel/characters/abc', '/api/marvel/characters/1.5', '/api/marvel/comics/abc']);

<?php

use App\Exceptions\UpstreamApiException;
use App\Services\ComicVineService;

/*
|--------------------------------------------------------------------------
| Search endpoints (T7)
|
| GET /api/search, GET /api/characters/{id}, GET /api/issues/{id}.
| ComicVineService is always mocked; messages come from api/routes/index.js.
|--------------------------------------------------------------------------
*/

test('search requires a query', function () {
    $this->mock(ComicVineService::class);

    $this->getJson('/api/search')
        ->assertStatus(422)
        ->assertExactJson(['error' => 'query is required', 'errors' => ['query' => ['query is required']]]);
});

test('search rejects an empty or whitespace-only query', function () {
    $this->mock(ComicVineService::class);

    $this->getJson('/api/search?query=%20%20')
        ->assertStatus(422)
        ->assertJsonPath('error', 'query is required');
});

test('search rejects a query longer than 200 characters', function () {
    $this->mock(ComicVineService::class);

    $this->getJson('/api/search?query='.str_repeat('a', 201))
        ->assertStatus(422)
        ->assertJsonPath('error', 'query is too long (max 200 chars)');
});

test('search rejects an unknown type', function () {
    $this->mock(ComicVineService::class);

    $this->getJson('/api/search?query=batman&type=weapon')
        ->assertStatus(422)
        ->assertJsonPath('error', 'Invalid type. Allowed: character, issue, volume, story_arc');
});

test('search rejects a non-positive or non-integer page', function (string $page) {
    $this->mock(ComicVineService::class);

    $this->getJson("/api/search?query=batman&page={$page}")
        ->assertStatus(422)
        ->assertJsonPath('error', 'page must be a positive integer');
})->with(['0', '-1', 'abc', '1.5']);

test('search returns the service payload unchanged', function () {
    $payload = [
        'results' => [['id' => 4005, 'name' => 'Batman', 'resource_type' => 'character']],
        'total' => 123,
        'page' => 2,
        'limit' => 20,
    ];

    $this->mock(ComicVineService::class)
        ->shouldReceive('search')
        ->once()
        ->with('batman', 'character', 2)
        ->andReturn($payload);

    $this->getJson('/api/search?query=batman&type=character&page=2')
        ->assertOk()
        ->assertExactJson($payload);
});

test('search trims the query and defaults type and page', function () {
    $this->mock(ComicVineService::class)
        ->shouldReceive('search')
        ->once()
        ->with('batman', 'character', 1)
        ->andReturn(['results' => [], 'total' => 0, 'page' => 1, 'limit' => 20]);

    $this->getJson('/api/search?query=%20%20batman%20%20')
        ->assertOk()
        ->assertJsonPath('page', 1)
        ->assertJsonPath('limit', 20);
});

test('character endpoint passes the service result through', function () {
    $character = ['id' => 4005, 'name' => 'Batman', 'image' => ['medium_url' => 'https://example.com/batman.jpg']];

    $this->mock(ComicVineService::class)
        ->shouldReceive('character')
        ->once()
        ->with(4005)
        ->andReturn($character);

    $this->getJson('/api/characters/4005')
        ->assertOk()
        ->assertExactJson($character);
});

test('issue endpoint passes the service result through', function () {
    $issue = ['id' => 9001, 'name' => 'Batman #1', 'issue_number' => '1', 'store_date' => '2026-01-07'];

    $this->mock(ComicVineService::class)
        ->shouldReceive('issue')
        ->once()
        ->with(9001)
        ->andReturn($issue);

    $this->getJson('/api/issues/9001')
        ->assertOk()
        ->assertExactJson($issue);
});

test('non-numeric ids do not match the routes', function (string $path) {
    $this->mock(ComicVineService::class);

    // The [0-9]+ route constraint rejects the id before any controller runs;
    // the shared API 404 handler from T1 renders the route-miss message.
    $this->getJson($path)
        ->assertNotFound()
        ->assertJsonStructure(['error']);
})->with(['/api/characters/abc', '/api/characters/1.5', '/api/issues/abc']);

test('upstream failure on search renders 502 with the express message', function () {
    $this->mock(ComicVineService::class)
        ->shouldReceive('search')
        ->andThrow(new UpstreamApiException('Failed to fetch from Comic Vine'));

    $this->getJson('/api/search?query=batman')
        ->assertStatus(502)
        ->assertExactJson(['error' => 'Failed to fetch from Comic Vine']);
});

test('upstream failure on character renders 502 with the express message', function () {
    $this->mock(ComicVineService::class)
        ->shouldReceive('character')
        ->andThrow(new UpstreamApiException('Failed to fetch character'));

    $this->getJson('/api/characters/4005')
        ->assertStatus(502)
        ->assertExactJson(['error' => 'Failed to fetch character']);
});

test('upstream failure on issue renders 502 with the express message', function () {
    $this->mock(ComicVineService::class)
        ->shouldReceive('issue')
        ->andThrow(new UpstreamApiException('Failed to fetch issue'));

    $this->getJson('/api/issues/9001')
        ->assertStatus(502)
        ->assertExactJson(['error' => 'Failed to fetch issue']);
});

<?php

use App\Exceptions\UpstreamApiException;
use App\Exceptions\UpstreamRateLimitedException;
use App\Services\GoogleBooksService;
use App\Services\SuperHeroService;

/*
||--------------------------------------------------------------------------
|| Enrichment endpoints (T8)
||
|| GET /api/enrich/character/{name}, GET /api/enrich/isbn/{isbn},
|| GET /api/enrich/book?title.
|| Messages come from api/routes/enrichment.js. Both services are mocked.
||--------------------------------------------------------------------------
*/

const RATE_LIMIT_MESSAGE = 'Google Books rate limit exceeded. Set GOOGLE_BOOKS_API_KEY in .env to increase the limit.';

test('enrich character rejects a blank name', function () {
    $this->mock(SuperHeroService::class);

    $this->getJson('/api/enrich/character/%20%20')
        ->assertStatus(422)
        ->assertExactJson(['error' => 'Valid character name is required (max 100 chars)', 'errors' => ['name' => ['Valid character name is required (max 100 chars)']]]);
});

test('enrich character rejects a name longer than 100 characters', function () {
    $this->mock(SuperHeroService::class);

    $this->getJson('/api/enrich/character/'.str_repeat('a', 101))
        ->assertStatus(422)
        ->assertJsonPath('error', 'Valid character name is required (max 100 chars)');
});

test('enrich character trims the name and returns the service payload', function () {
    $payload = [
        'id' => 1011334,
        'name' => 'Spider-Man',
        'powerstats' => ['intelligence' => 90],
        'appearance' => null,
        'biography' => ['fullName' => 'Peter Parker'],
        'connections' => null,
        'image' => null,
    ];

    $this->mock(SuperHeroService::class)
        ->shouldReceive('enrich')
        ->once()
        ->with('spider-man', null)
        ->andReturn($payload);

    $this->getJson('/api/enrich/character/%20spider-man%20')
        ->assertOk()
        ->assertExactJson($payload);
});

test('enrich character renders 404 when the service finds nothing', function () {
    $this->mock(SuperHeroService::class)
        ->shouldReceive('enrich')
        ->once()
        ->with('nobody', null)
        ->andReturn(null);

    $this->getJson('/api/enrich/character/nobody')
        ->assertNotFound()
        ->assertExactJson(['error' => 'Character not found in SuperHero API']);
});

test('enrich character renders 502 on upstream failure', function () {
    $this->mock(SuperHeroService::class)
        ->shouldReceive('enrich')
        ->andThrow(new UpstreamApiException('Failed to fetch SuperHero data'));

    $this->getJson('/api/enrich/character/spider-man')
        ->assertStatus(502)
        ->assertExactJson(['error' => 'Failed to fetch SuperHero data']);
});

test('enrich isbn rejects an invalid isbn', function (string $isbn) {
    $this->mock(GoogleBooksService::class);

    $this->getJson("/api/enrich/isbn/{$isbn}")
        ->assertStatus(422)
        ->assertExactJson(['error' => 'Valid ISBN-10 or ISBN-13 required', 'errors' => ['isbn' => ['Valid ISBN-10 or ISBN-13 required']]]);
})->with(['123', 'abcdefghij', '97803064061571']);

test('enrich isbn strips separators and returns the volume', function () {
    $volume = [
        'googleId' => 'abc123',
        'title' => 'Spider-Man: No Way Home',
        'isbn' => ['isbn_13' => '9780306406157'],
    ];

    $this->mock(GoogleBooksService::class)
        ->shouldReceive('lookupByIsbn')
        ->once()
        ->with('9780306406157')
        ->andReturn($volume);

    $this->getJson('/api/enrich/isbn/978-0-306-40615-7')
        ->assertOk()
        ->assertExactJson($volume);
});

test('enrich isbn accepts a 10 digit isbn ending in X', function () {
    $this->mock(GoogleBooksService::class)
        ->shouldReceive('lookupByIsbn')
        ->once()
        ->with('030640615X')
        ->andReturn(['googleId' => 'xyz', 'title' => 'A Book']);

    $this->getJson('/api/enrich/isbn/0-306-40615-X')
        ->assertOk()
        ->assertJsonPath('title', 'A Book');
});

test('enrich isbn renders 404 when the service finds nothing', function () {
    $this->mock(GoogleBooksService::class)
        ->shouldReceive('lookupByIsbn')
        ->once()
        ->with('0306406152')
        ->andReturn(null);

    $this->getJson('/api/enrich/isbn/0306406152')
        ->assertNotFound()
        ->assertExactJson(['error' => 'No book found for that ISBN']);
});

test('enrich isbn renders 429 on rate limit', function () {
    $this->mock(GoogleBooksService::class)
        ->shouldReceive('lookupByIsbn')
        ->andThrow(new UpstreamRateLimitedException(RATE_LIMIT_MESSAGE));

    $this->getJson('/api/enrich/isbn/0306406152')
        ->assertStatus(429)
        ->assertExactJson(['error' => RATE_LIMIT_MESSAGE]);
});

test('enrich isbn renders 502 on upstream failure', function () {
    $this->mock(GoogleBooksService::class)
        ->shouldReceive('lookupByIsbn')
        ->andThrow(new UpstreamApiException('Failed to fetch from Google Books'));

    $this->getJson('/api/enrich/isbn/0306406152')
        ->assertStatus(502)
        ->assertExactJson(['error' => 'Failed to fetch from Google Books']);
});

test('enrich book requires a title', function () {
    $this->mock(GoogleBooksService::class);

    $this->getJson('/api/enrich/book')
        ->assertStatus(422)
        ->assertExactJson(['error' => 'title query param is required', 'errors' => ['title' => ['title query param is required']]]);
});

test('enrich book rejects a blank title', function () {
    $this->mock(GoogleBooksService::class);

    $this->getJson('/api/enrich/book?title=%20%20')
        ->assertStatus(422)
        ->assertJsonPath('error', 'title query param is required');
});

test('enrich book rejects a title longer than 200 characters', function () {
    $this->mock(GoogleBooksService::class);

    $this->getJson('/api/enrich/book?title='.str_repeat('a', 201))
        ->assertStatus(422)
        ->assertJsonPath('error', 'title is too long (max 200 chars)');
});

test('enrich book trims the title and wraps results', function () {
    $results = [
        ['googleId' => 'abc123', 'title' => 'Batman: The Long Halloween'],
        ['googleId' => 'def456', 'title' => 'Batman: Year One'],
    ];

    $this->mock(GoogleBooksService::class)
        ->shouldReceive('searchByTitle')
        ->once()
        ->with('batman')
        ->andReturn($results);

    $this->getJson('/api/enrich/book?title=%20%20batman%20%20')
        ->assertOk()
        ->assertExactJson(['results' => $results]);
});

test('enrich book renders 429 on rate limit', function () {
    $this->mock(GoogleBooksService::class)
        ->shouldReceive('searchByTitle')
        ->andThrow(new UpstreamRateLimitedException(RATE_LIMIT_MESSAGE));

    $this->getJson('/api/enrich/book?title=batman')
        ->assertStatus(429)
        ->assertExactJson(['error' => RATE_LIMIT_MESSAGE]);
});

test('enrich book renders 502 on upstream failure', function () {
    $this->mock(GoogleBooksService::class)
        ->shouldReceive('searchByTitle')
        ->andThrow(new UpstreamApiException('Failed to fetch from Google Books'));

    $this->getJson('/api/enrich/book?title=batman')
        ->assertStatus(502)
        ->assertExactJson(['error' => 'Failed to fetch from Google Books']);
});

test('enrich character passes a trimmed realName hint to the service', function () {
    $this->mock(SuperHeroService::class)
        ->shouldReceive('enrich')->once()->with('Batman', 'Bruce Wayne')
        ->andReturn(['id' => 70, 'name' => 'Batman']);

    $this->getJson('/api/enrich/character/Batman?realName=%20Bruce%20Wayne%20')
        ->assertOk()
        ->assertJsonPath('id', 70);
});

test('enrich character ignores an overlong or non-string realName', function (string $query) {
    $this->mock(SuperHeroService::class)
        ->shouldReceive('enrich')->once()->with('Batman', null)
        ->andReturn(['id' => 69, 'name' => 'Batman']);

    $this->getJson('/api/enrich/character/Batman?'.$query)->assertOk();
})->with([
    'too long' => ['realName='.str_repeat('a', 101)],
    'array' => ['realName[]=x'],
    'blank' => ['realName=%20'],
]);

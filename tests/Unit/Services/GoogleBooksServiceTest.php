<?php

use App\Exceptions\UpstreamApiException;
use App\Exceptions\UpstreamRateLimitedException;
use App\Services\GoogleBooksService;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;
use Tests\TestCase;

uses(TestCase::class);

const T6_VOLUMES_URL = 'https://www.googleapis.com/books/v1/volumes*';

function t6Volume(array $overrides = []): array
{
    return array_replace_recursive([
        'id' => 'abc123',
        'volumeInfo' => [
            'title' => 'Watchmen',
            'authors' => ['Alan Moore'],
            'publisher' => 'DC Comics',
            'publishedDate' => '1987',
            'pageCount' => 416,
            'categories' => ['Comics'],
            'industryIdentifiers' => [
                ['type' => 'ISBN_10', 'identifier' => '0930289234'],
                ['type' => 'ISBN_13', 'identifier' => '9780930289232'],
            ],
            'previewLink' => 'https://books.example/preview',
            'imageLinks' => ['thumbnail' => 'https://books.example/t.jpg'],
        ],
        'saleInfo' => [
            'listPrice' => ['amount' => 19.99, 'currencyCode' => 'USD'],
            'retailPrice' => ['amount' => 14.99, 'currencyCode' => 'USD'],
        ],
    ], $overrides);
}

beforeEach(function () {
    Sleep::fake();
    config()->set('services.google_books.key', null);
});

it('normalizes a volume exactly like the Express service', function () {
    Http::fake([T6_VOLUMES_URL => Http::response(['items' => [t6Volume()]])]);

    $results = (new GoogleBooksService)->searchByTitle('Watchmen');

    expect($results)->toBe([[
        'googleId' => 'abc123',
        'title' => 'Watchmen',
        'authors' => ['Alan Moore'],
        'publisher' => 'DC Comics',
        'publishedDate' => '1987',
        'pageCount' => 416,
        'categories' => ['Comics'],
        'isbn' => ['isbn_10' => '0930289234', 'isbn_13' => '9780930289232'],
        'listPrice' => ['amount' => 19.99, 'currency' => 'USD'],
        'retailPrice' => ['amount' => 14.99, 'currency' => 'USD'],
        'previewLink' => 'https://books.example/preview',
        'thumbnail' => 'https://books.example/t.jpg',
    ]]);
});

it('fills defaults for a sparse volume', function () {
    Http::fake([T6_VOLUMES_URL => Http::response(['items' => [['id' => 'x']]])]);

    expect((new GoogleBooksService)->searchByTitle('x')[0])->toBe([
        'googleId' => 'x',
        'title' => null,
        'authors' => [],
        'publisher' => null,
        'publishedDate' => null,
        'pageCount' => null,
        'categories' => [],
        'isbn' => [],
        'listPrice' => null,
        'retailPrice' => null,
        'previewLink' => null,
        'thumbnail' => null,
    ]);
});

it('returns an empty list when there are no items', function () {
    Http::fake([T6_VOLUMES_URL => Http::response(['totalItems' => 0])]);

    expect((new GoogleBooksService)->searchByTitle('zzz'))->toBe([]);
});

it('sends the title query params and user agent without a key when none is set', function () {
    Http::fake([T6_VOLUMES_URL => Http::response(['items' => []])]);

    (new GoogleBooksService)->searchByTitle('Watchmen');

    Http::assertSent(function (Request $request) {
        parse_str((string) parse_url($request->url(), PHP_URL_QUERY), $query);

        return $request->header('User-Agent') === ['ComicUniverseSearchEngine']
            && $query['q'] === 'Watchmen+comics'
            && $query['maxResults'] === '10'
            && $query['printType'] === 'books'
            && ! array_key_exists('key', $query);
    });
});

it('sends the key only when configured', function () {
    config()->set('services.google_books.key', 'g-key');
    Http::fake([T6_VOLUMES_URL => Http::response(['items' => []])]);

    (new GoogleBooksService)->searchByTitle('Watchmen');

    Http::assertSent(function (Request $request) {
        parse_str((string) parse_url($request->url(), PHP_URL_QUERY), $query);

        return ($query['key'] ?? null) === 'g-key';
    });
});

it('looks up an ISBN and returns the first normalized item', function () {
    Http::fake([T6_VOLUMES_URL => Http::response(['items' => [t6Volume(), t6Volume(['id' => 'second'])]])]);

    $book = (new GoogleBooksService)->lookupByIsbn('9780930289232');

    expect($book['googleId'])->toBe('abc123')
        ->and($book['isbn']['isbn_13'])->toBe('9780930289232');

    Http::assertSent(function (Request $request) {
        parse_str((string) parse_url($request->url(), PHP_URL_QUERY), $query);

        return $query['q'] === 'isbn:9780930289232' && $query['maxResults'] === '1';
    });
});

it('returns null for an unknown ISBN', function () {
    Http::fake([T6_VOLUMES_URL => Http::response(['totalItems' => 0])]);

    expect((new GoogleBooksService)->lookupByIsbn('0000000000'))->toBeNull();
});

it('throws a rate limit exception after three 429 responses', function () {
    Http::fake([T6_VOLUMES_URL => Http::response('', 429)]);

    try {
        (new GoogleBooksService)->searchByTitle('Watchmen');
    } catch (UpstreamRateLimitedException $e) {
        expect($e->getMessage())->toBe('Google Books rate limit exceeded. Set GOOGLE_BOOKS_API_KEY in .env to increase the limit.')
            ->and($e->status())->toBe(429);
        Http::assertSentCount(3);
        Sleep::assertSleptTimes(2);

        return;
    }

    $this->fail('Expected UpstreamRateLimitedException');
});

it('succeeds when a 429 is followed by a 200', function () {
    Http::fake([T6_VOLUMES_URL => Http::sequence()
        ->push('', 429)
        ->push(['items' => [t6Volume()]]),
    ]);

    expect((new GoogleBooksService)->searchByTitle('Watchmen'))->toHaveCount(1);
    Http::assertSentCount(2);
});

it('does not retry other failures', function () {
    Http::fake([T6_VOLUMES_URL => Http::response('', 500)]);

    try {
        (new GoogleBooksService)->searchByTitle('Watchmen');
    } catch (UpstreamApiException $e) {
        expect($e)->not->toBeInstanceOf(UpstreamRateLimitedException::class)
            ->and($e->getMessage())->toBe('Failed to fetch from Google Books');
        Http::assertSentCount(1);

        return;
    }

    $this->fail('Expected UpstreamApiException');
});

it('keeps the api key out of the exception on connection failure', function () {
    config()->set('services.google_books.key', 'SECRETKEY');
    Http::fake([T6_VOLUMES_URL => fn () => throw new ConnectionException('cURL error 28 for https://www.googleapis.com/books/v1/volumes?q=a&key=SECRETKEY')]);

    try {
        (new GoogleBooksService)->searchByTitle('a');
    } catch (UpstreamApiException $e) {
        expect($e->getMessage())->toBe('Failed to fetch from Google Books')
            ->and((string) $e->getPrevious()?->getMessage())->not->toContain('SECRETKEY');

        return;
    }

    $this->fail('Expected UpstreamApiException');
});

<?php

namespace App\Services;

use App\Exceptions\UpstreamApiException;
use App\Exceptions\UpstreamRateLimitedException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

/**
 * Client for the Google Books API.
 *
 * Port of api/services/googleBooksService.js: 429 responses are retried
 * twice (1s, then 2s), and volumes are normalized to the Express field names.
 */
class GoogleBooksService
{
    private const BASE_URL = 'https://www.googleapis.com/books/v1';

    private const USER_AGENT = 'ComicUniverseSearchEngine';

    private const TIMEOUT = 8;

    /**
     * @return list<array<string, mixed>>
     */
    public function searchByTitle(string $title): array
    {
        $data = $this->get([
            'q' => "{$title}+comics",
            'maxResults' => 10,
            'printType' => 'books',
        ]);

        return array_map(fn (array $item) => $this->normalize($item), $data['items'] ?? []);
    }

    public function lookupByIsbn(string $isbn): ?array
    {
        $data = $this->get([
            'q' => "isbn:{$isbn}",
            'maxResults' => 1,
        ]);

        $item = $data['items'][0] ?? null;

        return $item === null ? null : $this->normalize($item);
    }

    private function get(array $params): array
    {
        $key = config('services.google_books.key');

        if (filled($key)) {
            $params['key'] = $key;
        }

        $message = 'Failed to fetch from Google Books';

        try {
            $response = Http::baseUrl(self::BASE_URL)
                ->timeout(self::TIMEOUT)
                ->withHeaders(['User-Agent' => self::USER_AGENT])
                ->retry(
                    3,
                    fn (int $attempt) => $attempt * 1000,
                    fn ($e) => $e instanceof RequestException && $e->response->status() === 429,
                    throw: false,
                )
                ->get('/volumes', $params);
        } catch (ConnectionException $e) {
            throw UpstreamApiException::fromTransportFailure($message, $e);
        }

        return $this->handle($response, $message);
    }

    private function handle(Response $response, string $message): array
    {
        if ($response->status() === 429) {
            throw new UpstreamRateLimitedException(
                'Google Books rate limit exceeded. Set GOOGLE_BOOKS_API_KEY in .env to increase the limit.'
            );
        }

        if ($response->failed()) {
            throw new UpstreamApiException($message);
        }

        return $response->json() ?? [];
    }

    private function normalize(array $item): array
    {
        $info = $item['volumeInfo'] ?? [];
        $sale = $item['saleInfo'] ?? [];

        $isbn = [];
        foreach ($info['industryIdentifiers'] ?? [] as $identifier) {
            $isbn[str_replace('-', '_', strtolower($identifier['type']))] = $identifier['identifier'];
        }

        return [
            'googleId' => $item['id'] ?? null,
            'title' => $info['title'] ?? null,
            'authors' => $info['authors'] ?? [],
            'publisher' => $info['publisher'] ?? null,
            'publishedDate' => $info['publishedDate'] ?? null,
            'pageCount' => ($info['pageCount'] ?? 0) ?: null,
            'categories' => $info['categories'] ?? [],
            'isbn' => $isbn,
            'listPrice' => $this->price($sale['listPrice'] ?? null),
            'retailPrice' => $this->price($sale['retailPrice'] ?? null),
            'previewLink' => $info['previewLink'] ?? null,
            'thumbnail' => $info['imageLinks']['thumbnail'] ?? null,
        ];
    }

    private function price(?array $price): ?array
    {
        return $price === null
            ? null
            : ['amount' => $price['amount'], 'currency' => $price['currencyCode']];
    }
}

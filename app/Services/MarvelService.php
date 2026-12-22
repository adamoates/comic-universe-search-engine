<?php

namespace App\Services;

use App\Exceptions\UpstreamApiException;
use App\Exceptions\UpstreamNotConfiguredException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use InvalidArgumentException;

/**
 * Client for the Marvel Comics API (https://developer.marvel.com).
 *
 * Port of api/services/marvelService.js: every request is signed with
 * ts + apikey + md5(ts + private + public), and responses are normalized
 * to the same field names the Express service returned.
 */
class MarvelService
{
    private const BASE_URL = 'https://gateway.marvel.com/v1/public';

    private const USER_AGENT = 'ComicUniverseSearchEngine';

    private const LIMIT = 20;

    private const TIMEOUT = 10;

    public function isConfigured(): bool
    {
        return filled($this->publicKey()) && filled($this->privateKey());
    }

    /**
     * Search characters, comics or series. $type ∈ character, comic, series.
     *
     * @return array{results: array, total: int, page: int, limit: int}
     */
    public function search(string $query, string $type, int $page): array
    {
        $this->ensureConfigured();

        return Cache::remember(
            "marvel:search:{$type}:".md5($query).":{$page}",
            $this->cacheTtl('search'),
            fn () => $this->fetchSearch($query, $type, $page),
        );
    }

    /**
     * A single character, or null when the id is unknown.
     */
    public function character(int $id): ?array
    {
        $this->ensureConfigured();

        return Cache::remember(
            "marvel:character:{$id}",
            $this->cacheTtl('detail'),
            function () use ($id) {
                $data = $this->get("/characters/{$id}", [], 'Failed to fetch Marvel character');

                $result = $data['results'][0] ?? null;

                return $result === null ? null : $this->normalizeCharacter($result);
            },
        );
    }

    /**
     * A single comic, or null when the id is unknown.
     */
    public function comic(int $id): ?array
    {
        $this->ensureConfigured();

        return Cache::remember(
            "marvel:comic:{$id}",
            $this->cacheTtl('detail'),
            function () use ($id) {
                $data = $this->get("/comics/{$id}", [], 'Failed to fetch Marvel comic');

                $result = $data['results'][0] ?? null;

                return $result === null ? null : $this->normalizeComic($result);
            },
        );
    }

    private function fetchSearch(string $query, string $type, int $page): array
    {
        [$path, $param] = match ($type) {
            'character' => ['/characters', 'nameStartsWith'],
            'comic' => ['/comics', 'titleStartsWith'],
            'series' => ['/series', 'titleStartsWith'],
            default => throw new InvalidArgumentException("Unsupported Marvel search type [{$type}]."),
        };

        $data = $this->get($path, [
            $param => $query,
            'limit' => self::LIMIT,
            'offset' => ($page - 1) * self::LIMIT,
        ], 'Failed to fetch from Marvel API');

        $normalizer = match ($type) {
            'character' => fn (array $item) => $this->normalizeCharacter($item),
            'comic' => fn (array $item) => $this->normalizeComic($item),
            'series' => fn (array $item) => $this->normalizeSeries($item),
        };

        return [
            'results' => array_map($normalizer, $data['results'] ?? []),
            'total' => $data['total'] ?? 0,
            'page' => $page,
            'limit' => self::LIMIT,
        ];
    }

    /**
     * Signed GET against the Marvel gateway; returns the `data` object.
     */
    private function get(string $path, array $query, string $failureMessage): array
    {
        $ts = (string) now()->getTimestampMs();

        try {
            $response = Http::baseUrl(self::BASE_URL)
                ->timeout(self::TIMEOUT)
                ->withHeaders(['User-Agent' => self::USER_AGENT])
                ->get($path, array_merge([
                    'ts' => $ts,
                    'apikey' => $this->publicKey(),
                    'hash' => md5($ts.$this->privateKey().$this->publicKey()),
                ], $query));
        } catch (ConnectionException $e) {
            throw UpstreamApiException::fromTransportFailure($failureMessage, $e);
        }

        // Marvel answers an unknown id with 404: treat it as "no results", so callers return null.
        if ($response->status() === 404) {
            return [];
        }

        if ($response->failed()) {
            throw new UpstreamApiException($failureMessage);
        }

        return $response->json('data', []);
    }

    private function normalizeCharacter(array $c): array
    {
        return [
            'id' => $c['id'],
            'name' => $c['name'],
            'deck' => ($c['description'] ?? '') !== '' ? $c['description'] : null,
            'image' => $this->normalizeImage($c['thumbnail'] ?? null),
            'publisher' => ['name' => 'Marvel'],
            'source' => 'marvel',
        ];
    }

    private function normalizeComic(array $c): array
    {
        $price = collect($c['prices'] ?? [])->firstWhere('type', 'printPrice');

        $storeDate = collect($c['dates'] ?? [])->firstWhere('type', 'onsaleDate')['date'] ?? null;

        return [
            'id' => $c['id'],
            'name' => $c['title'],
            'issue_number' => $c['issueNumber'] ?? null,
            'deck' => ($c['description'] ?? '') !== '' ? $c['description'] : null,
            'image' => $this->normalizeImage($c['thumbnail'] ?? null),
            'cover_price' => $price !== null ? sprintf('$%.2f', $price['price']) : null,
            'page_count' => ($c['pageCount'] ?? 0) ?: null,
            'person_credits' => array_map(
                fn (array $creator) => ['name' => $creator['name'], 'role' => $creator['role']],
                $c['creators']['items'] ?? [],
            ),
            'store_date' => $storeDate !== null ? substr($storeDate, 0, 10) : null,
            'publisher' => ['name' => 'Marvel'],
            'source' => 'marvel',
        ];
    }

    private function normalizeSeries(array $s): array
    {
        return [
            'id' => $s['id'],
            'name' => $s['title'],
            'deck' => ($s['description'] ?? '') !== '' ? $s['description'] : null,
            'image' => $this->normalizeImage($s['thumbnail'] ?? null),
            'publisher' => ['name' => 'Marvel'],
            'source' => 'marvel',
        ];
    }

    private function normalizeImage(?array $thumbnail): ?array
    {
        if ($thumbnail === null) {
            return null;
        }

        // Marvel serves http:// paths; its CDN also answers on https. Portrait
        // uncanny (300x450) fills a result card, detail and the original fill
        // the detail view.
        $path = preg_replace('#^http://#', 'https://', $thumbnail['path']);
        $ext = $thumbnail['extension'];

        return [
            'small_url' => "{$path}/portrait_uncanny.{$ext}",
            'medium_url' => "{$path}/detail.{$ext}",
            'super_url' => "{$path}.{$ext}",
        ];
    }

    private function ensureConfigured(): void
    {
        if (! $this->isConfigured()) {
            throw new UpstreamNotConfiguredException('Marvel API keys not configured');
        }
    }

    private function cacheTtl(string $kind): int
    {
        return (int) config("services.marvel.cache_ttl.{$kind}", $kind === 'search' ? 300 : 1800);
    }

    private function publicKey(): ?string
    {
        return config('services.marvel.public_key');
    }

    private function privateKey(): ?string
    {
        return config('services.marvel.private_key');
    }
}

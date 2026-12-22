<?php

namespace App\Services;

use App\Exceptions\UpstreamApiException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

/**
 * Client for the akabab SuperHero API (no key required).
 *
 * Port of api/services/superHeroService.js: the full hero list is fetched
 * once, cached for 24 hours, and searched in memory.
 */
class SuperHeroService
{
    private const ALL_URL = 'https://akabab.github.io/superhero-api/api/all.json';

    private const USER_AGENT = 'ComicUniverseSearchEngine';

    private const TIMEOUT = 8;

    private const CACHE_KEY = 'superhero:all';

    private const CACHE_TTL = 86400; // 24 hours

    /**
     * Enrichment data for the first hero whose name or full name contains $name, or null.
     *
     * @return array{id: int, name: string, powerstats: mixed, appearance: mixed, biography: mixed, connections: mixed, image: mixed}|null
     */
    public function enrich(string $name): ?array
    {
        $needle = mb_strtolower($name);

        foreach ($this->allHeroes() as $hero) {
            $heroName = mb_strtolower((string) ($hero['name'] ?? ''));
            $fullName = mb_strtolower((string) ($hero['biography']['fullName'] ?? ''));

            if (str_contains($heroName, $needle) || str_contains($fullName, $needle)) {
                return [
                    'id' => $hero['id'],
                    'name' => $hero['name'],
                    'powerstats' => $hero['powerstats'] ?? null,
                    'appearance' => $hero['appearance'] ?? null,
                    'biography' => $hero['biography'] ?? null,
                    'connections' => $hero['connections'] ?? null,
                    'image' => $hero['images'] ?? null,
                ];
            }
        }

        return null;
    }

    private function allHeroes(): array
    {
        return Cache::remember(self::CACHE_KEY, self::CACHE_TTL, function () {
            $message = 'Failed to fetch SuperHero data';

            try {
                $response = Http::timeout(self::TIMEOUT)
                    ->withHeaders(['User-Agent' => self::USER_AGENT])
                    ->get(self::ALL_URL);
            } catch (ConnectionException $e) {
                throw UpstreamApiException::fromTransportFailure($message, $e);
            }

            if ($response->failed() || ! is_array($response->json())) {
                throw new UpstreamApiException($message);
            }

            return $response->json();
        });
    }
}

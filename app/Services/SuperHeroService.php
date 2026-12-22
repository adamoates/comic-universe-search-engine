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
     * Enrichment data for the best hero whose name or full name contains $name,
     * or null. Several entries can share a name (two "Batman"s), so matches are
     * ranked: an exact name match beats a longer name, and a full name sharing
     * words with $realName (from Comic Vine) beats both. Ties keep list order.
     *
     * @return array{id: int, name: string, powerstats: mixed, appearance: mixed, biography: mixed, connections: mixed, image: mixed}|null
     */
    public function enrich(string $name, ?string $realName = null): ?array
    {
        $needle = mb_strtolower($name);
        $realWords = self::words($realName ?? '');
        $best = null;
        $bestScore = -1;

        foreach ($this->allHeroes() as $hero) {
            $heroName = mb_strtolower((string) ($hero['name'] ?? ''));
            $fullName = mb_strtolower((string) ($hero['biography']['fullName'] ?? ''));

            if (! str_contains($heroName, $needle) && ! str_contains($fullName, $needle)) {
                continue;
            }

            $score = ($heroName === $needle ? 1 : 0)
                + 2 * count(array_intersect(self::words($fullName), $realWords));

            if ($score > $bestScore) {
                [$best, $bestScore] = [$hero, $score];
            }
        }

        if ($best === null) {
            return null;
        }

        return [
            'id' => $best['id'],
            'name' => $best['name'],
            'powerstats' => $best['powerstats'] ?? null,
            'appearance' => $best['appearance'] ?? null,
            'biography' => $best['biography'] ?? null,
            'connections' => $best['connections'] ?? null,
            'image' => $best['images'] ?? null,
        ];
    }

    /**
     * Distinct lowercase words of three or more letters, for name comparison.
     *
     * @return list<string>
     */
    private static function words(string $text): array
    {
        preg_match_all('/\p{L}{3,}/u', mb_strtolower($text), $m);

        return array_values(array_unique($m[0]));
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

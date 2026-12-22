<?php

namespace App\Services;

use App\Exceptions\UpstreamApiException;
use App\Exceptions\UpstreamNotConfiguredException;
use Closure;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

/**
 * Comic Vine API client.
 *
 * Ports the calls from api/routes/index.js and api/services/releaseChecker.js:
 * same endpoints, same field lists, same search semantics (story arcs go
 * through /story_arcs/ because /search/ ignores resources=story_arc).
 * Every method returns decoded arrays and throws UpstreamApiException on
 * HTTP errors or timeouts, UpstreamNotConfiguredException when the key
 * is empty. Responses are cached per the keys and TTLs in config/comic_vine.php.
 */
class ComicVineService
{
    private const SEARCH_LIMIT = 20;

    private const UPSTREAM_ERROR_MESSAGE = 'Failed to fetch from Comic Vine';

    /**
     * Search characters, issues, volumes or story arcs.
     *
     * @return array{results: array, total: int, page: int, limit: int}
     */
    public function search(string $query, string $type, int $page): array
    {
        $query = trim($query);
        $this->apiKey();

        $offset = max($page - 1, 0) * self::SEARCH_LIMIT;
        $cacheKey = "cv:search:{$type}:".md5($query).":{$page}";

        $data = Cache::remember(
            $cacheKey,
            config('comic_vine.cache_ttl.search'),
            fn () => $type === 'story_arc'
                ? $this->fetch('/story_arcs/', [
                    'api_key' => $this->apiKey(),
                    'format' => 'json',
                    'filter' => "name:{$query}",
                    'limit' => self::SEARCH_LIMIT,
                    'offset' => $offset,
                ])
                : $this->fetch('/search/', [
                    'query' => $query,
                    'resources' => $type,
                    'limit' => self::SEARCH_LIMIT,
                    'offset' => $offset,
                    'format' => 'json',
                    'api_key' => $this->apiKey(),
                ]),
        );

        return [
            'results' => $data['results'] ?? [],
            'total' => (int) ($data['number_of_total_results'] ?? 0),
            'page' => $page,
            'limit' => self::SEARCH_LIMIT,
        ];
    }

    /**
     * Character detail (api/routes/index.js field list).
     */
    public function character(int $id): array
    {
        return $this->results("cv:character:{$id}", config('comic_vine.cache_ttl.detail'), fn () => $this->fetch(
            "/character/4005-{$id}/",
            [
                'api_key' => $this->apiKey(),
                'format' => 'json',
                'field_list' => 'name,real_name,aliases,deck,description,image,publisher,first_appeared_in_issue,powers,teams,origin,gender,birth',
            ],
            'Failed to fetch character',
        ));
    }

    /**
     * Issue detail (api/routes/index.js field list).
     */
    public function issue(int $id): array
    {
        return $this->results("cv:issue:{$id}", config('comic_vine.cache_ttl.issue'), fn () => $this->fetch(
            "/issue/4000-{$id}/",
            [
                'api_key' => $this->apiKey(),
                'format' => 'json',
                'field_list' => 'name,issue_number,store_date,cover_date,deck,description,image,volume,person_credits,cover_price,page_count',
            ],
            'Failed to fetch issue',
        ));
    }

    /**
     * Issues of a volume (api/services/releaseChecker.js field list).
     */
    public function volumeIssues(int $id): array
    {
        return $this->results("cv:volume-issues:{$id}", config('comic_vine.cache_ttl.detail'), fn () => $this->fetch(
            "/volume/4050-{$id}/",
            [
                'api_key' => $this->apiKey(),
                'format' => 'json',
                'field_list' => 'issues,name,id',
            ],
        ));
    }

    /**
     * Issue credits of a character (api/services/releaseChecker.js field list).
     */
    public function characterIssues(int $id): array
    {
        return $this->results("cv:character-issues:{$id}", config('comic_vine.cache_ttl.detail'), fn () => $this->fetch(
            "/character/4005-{$id}/",
            [
                'api_key' => $this->apiKey(),
                'format' => 'json',
                'field_list' => 'issue_credits,name,id',
            ],
        ));
    }

    /**
     * Issues of a story arc (api/services/releaseChecker.js field list).
     */
    public function storyArcIssues(int $id): array
    {
        return $this->results("cv:story-arc-issues:{$id}", config('comic_vine.cache_ttl.detail'), fn () => $this->fetch(
            "/story_arc/4045-{$id}/",
            [
                'api_key' => $this->apiKey(),
                'format' => 'json',
                'field_list' => 'issues,name,id',
            ],
        ));
    }

    /**
     * Issue detail for release checking (api/services/releaseChecker.js field list).
     */
    public function issueDetail(int $id): array
    {
        return $this->results("cv:issue-detail:{$id}", config('comic_vine.cache_ttl.detail'), fn () => $this->fetch(
            "/issue/4000-{$id}/",
            [
                'api_key' => $this->apiKey(),
                'format' => 'json',
                'field_list' => 'id,name,issue_number,store_date,cover_date,volume,image,deck,description',
            ],
        ));
    }

    /**
     * Cached `results` object of a single-record or list call.
     */
    private function results(string $cacheKey, int $ttl, Closure $request): array
    {
        $data = Cache::remember($cacheKey, $ttl, $request);

        return $data['results'] ?? [];
    }

    /**
     * @param  array<string, string|int>  $query
     * @return array<string, mixed>
     */
    private function fetch(string $path, array $query, string $errorMessage = self::UPSTREAM_ERROR_MESSAGE): array
    {
        try {
            $response = Http::baseUrl(config('comic_vine.base_url'))
                ->timeout(config('comic_vine.timeout'))
                ->withHeaders([
                    'User-Agent' => config('comic_vine.user_agent'),
                    'Accept' => 'application/json',
                ])
                ->get($path, $query);
        } catch (ConnectionException $e) {
            throw UpstreamApiException::fromTransportFailure($errorMessage, $e);
        }

        if ($response->failed()) {
            throw new UpstreamApiException($errorMessage);
        }

        return $response->json() ?? [];
    }

    private function apiKey(): string
    {
        $key = (string) config('comic_vine.api_key');

        if ($key === '') {
            throw new UpstreamNotConfiguredException('COMIC_VINE_API_KEY is not set in .env');
        }

        return $key;
    }
}

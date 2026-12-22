<?php

namespace App\Http\Controllers;

use App\Http\Requests\BookSearchRequest;
use App\Services\GoogleBooksService;
use App\Services\SuperHeroService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * Public enrichment endpoints (api/routes/enrichment.js):
 * GET /api/enrich/character/{name}, GET /api/enrich/isbn/{isbn}, GET /api/enrich/book.
 * Upstream failures surface as UpstreamApiException subclasses (502, or 429 for
 * Google Books rate limits) and render via the exception handler.
 */
class EnrichmentController extends Controller
{
    public function __construct(
        private readonly SuperHeroService $superHero,
        private readonly GoogleBooksService $googleBooks,
    ) {}

    public function character(Request $request, string $name): JsonResponse
    {
        $name = trim($name);

        if ($name === '' || mb_strlen($name) > 100) {
            throw ValidationException::withMessages([
                'name' => ['Valid character name is required (max 100 chars)'],
            ]);
        }

        // Optional hint (the Comic Vine real name) to pick between heroes that share a name.
        $realName = $request->query('realName');
        $realName = is_string($realName) && trim($realName) !== '' && mb_strlen(trim($realName)) <= 100
            ? trim($realName)
            : null;

        $result = $this->superHero->enrich($name, $realName);

        if ($result === null) {
            return response()->json(['error' => 'Character not found in SuperHero API'], 404);
        }

        return response()->json($result);
    }

    public function isbn(string $isbn): JsonResponse
    {
        // Same sanitisation as Express: keep digits and X only, then require 10 or 13.
        $isbn = preg_replace('/[^0-9Xx]/', '', $isbn);

        if (! in_array(strlen($isbn), [10, 13], true)) {
            throw ValidationException::withMessages([
                'isbn' => ['Valid ISBN-10 or ISBN-13 required'],
            ]);
        }

        $result = $this->googleBooks->lookupByIsbn($isbn);

        if ($result === null) {
            return response()->json(['error' => 'No book found for that ISBN'], 404);
        }

        return response()->json($result);
    }

    public function book(BookSearchRequest $request): JsonResponse
    {
        return response()->json([
            'results' => $this->googleBooks->searchByTitle($request->validated('title')),
        ]);
    }
}

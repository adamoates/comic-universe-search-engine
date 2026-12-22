<?php

namespace App\Http\Controllers;

use App\Http\Requests\MarvelSearchRequest;
use App\Services\MarvelService;
use Illuminate\Http\JsonResponse;

/**
 * Public Marvel endpoints (api/routes/marvel.js):
 * GET /api/marvel/search, GET /api/marvel/characters/{id}, GET /api/marvel/comics/{id}.
 * Upstream failures surface as UpstreamApiException subclasses (502, or 503 when
 * the keys are unset) and render via the exception handler in bootstrap/app.php.
 */
class MarvelController extends Controller
{
    public function __construct(private readonly MarvelService $marvel) {}

    public function search(MarvelSearchRequest $request): JsonResponse
    {
        return response()->json($this->marvel->search(
            $request->validated('query'),
            $request->validated('type'),
            (int) $request->validated('page'),
        ));
    }

    public function character(int $id): JsonResponse
    {
        $character = $this->marvel->character($id);

        if ($character === null) {
            return response()->json(['error' => 'Character not found'], 404);
        }

        return response()->json($character);
    }

    public function comic(int $id): JsonResponse
    {
        $comic = $this->marvel->comic($id);

        if ($comic === null) {
            return response()->json(['error' => 'Comic not found'], 404);
        }

        return response()->json($comic);
    }
}

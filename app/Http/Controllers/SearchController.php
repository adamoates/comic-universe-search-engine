<?php

namespace App\Http\Controllers;

use App\Http\Requests\SearchRequest;
use App\Services\ComicVineService;
use Illuminate\Http\JsonResponse;

/**
 * Public search endpoints (api/routes/index.js):
 * GET /api/search, GET /api/characters/{id}, GET /api/issues/{id}.
 * Upstream failures surface as UpstreamApiException and render as 502
 * `{ "error": <message> }` via the exception handler in bootstrap/app.php.
 */
class SearchController extends Controller
{
    public function __construct(private readonly ComicVineService $comicVine) {}

    public function search(SearchRequest $request): JsonResponse
    {
        return response()->json($this->comicVine->search(
            $request->validated('query'),
            $request->validated('type'),
            (int) $request->validated('page'),
        ));
    }

    public function character(int $id): JsonResponse
    {
        return response()->json($this->comicVine->character($id));
    }

    public function issue(int $id): JsonResponse
    {
        return response()->json($this->comicVine->issue($id));
    }
}

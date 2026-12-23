<?php

use App\Http\Controllers\EnrichmentController;
use App\Http\Controllers\MarvelController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\ReleaseController;
use App\Http\Controllers\SearchController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

// Auth
Route::middleware('auth:sanctum')->get('/user', fn (Request $request) => $request->user());

// Public session check for the SPA's startup: 200 with a null user when signed
// out, so loading the app never logs a 401. /api/user keeps its 401 contract.
Route::get('/session', fn () => ['user' => auth('sanctum')->user()]);

// Search
Route::get('/search', [SearchController::class, 'search']);
Route::get('/characters/{id}', [SearchController::class, 'character'])->whereNumber('id');
Route::get('/issues/{id}', [SearchController::class, 'issue'])->whereNumber('id');

// Marvel (T8, public)
Route::prefix('marvel')->group(function () {
    Route::get('/search', [MarvelController::class, 'search']);
    Route::get('/characters/{id}', [MarvelController::class, 'character'])->whereNumber('id');
    Route::get('/comics/{id}', [MarvelController::class, 'comic'])->whereNumber('id');
});

// Enrichment (T8, public)
Route::prefix('enrich')->group(function () {
    Route::get('/character/{name}', [EnrichmentController::class, 'character']);
    Route::get('/isbn/{isbn}', [EnrichmentController::class, 'isbn']);
    Route::get('/book', [EnrichmentController::class, 'book']);
});

// Releases (per-user tracking, T9)
Route::middleware('auth:sanctum')->group(function () {
    Route::get('/releases/tracked', [ReleaseController::class, 'tracked']);
    Route::post('/releases/track', [ReleaseController::class, 'track']);
    Route::delete('/releases/track/{id}', [ReleaseController::class, 'untrack'])->whereNumber('id');
    Route::get('/releases/upcoming', [ReleaseController::class, 'upcoming']);
    Route::get('/releases/new-this-week', [ReleaseController::class, 'newThisWeek']);
    Route::post('/releases/check', [ReleaseController::class, 'check']);
});

// Notifications (T10, per-user; read-all before {id}/read)
Route::middleware('auth:sanctum')->prefix('releases/notifications')->group(function () {
    Route::get('/', [NotificationController::class, 'index']);
    Route::put('/read-all', [NotificationController::class, 'markAllRead']);
    Route::put('/{id}/read', [NotificationController::class, 'markRead'])->whereNumber('id');
});

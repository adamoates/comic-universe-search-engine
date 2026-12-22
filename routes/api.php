<?php

use App\Http\Controllers\ReleaseController;
use App\Http\Controllers\SearchController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

// Auth
Route::middleware('auth:sanctum')->get('/user', fn (Request $request) => $request->user());

// Search
Route::get('/search', [SearchController::class, 'search']);
Route::get('/characters/{id}', [SearchController::class, 'character'])->whereNumber('id');
Route::get('/issues/{id}', [SearchController::class, 'issue'])->whereNumber('id');

// Releases (per-user tracking, T9)
Route::middleware('auth:sanctum')->group(function () {
    Route::get('/releases/tracked', [ReleaseController::class, 'tracked']);
    Route::post('/releases/track', [ReleaseController::class, 'track']);
    Route::delete('/releases/track/{id}', [ReleaseController::class, 'untrack'])->whereNumber('id');
    Route::get('/releases/upcoming', [ReleaseController::class, 'upcoming']);
    Route::post('/releases/check', [ReleaseController::class, 'check']);
});

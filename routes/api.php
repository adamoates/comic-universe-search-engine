<?php

use App\Http\Controllers\SearchController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

// Auth
Route::middleware('auth:sanctum')->get('/user', fn (Request $request) => $request->user());

// Search
Route::get('/search', [SearchController::class, 'search']);
Route::get('/characters/{id}', [SearchController::class, 'character'])->whereNumber('id');
Route::get('/issues/{id}', [SearchController::class, 'issue'])->whereNumber('id');

<?php

use Illuminate\Support\Facades\Route;

Route::get('/', fn () => ['status' => 'ok']);

require __DIR__.'/auth.php';

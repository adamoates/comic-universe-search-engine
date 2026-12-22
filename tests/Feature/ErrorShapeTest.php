<?php

use App\Exceptions\UpstreamApiException;
use App\Exceptions\UpstreamNotConfiguredException;
use App\Exceptions\UpstreamRateLimitedException;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Session\TokenMismatchException;
use Illuminate\Support\Facades\Route;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/*
|--------------------------------------------------------------------------
| JSON error shape
|--------------------------------------------------------------------------
|
| Every api/* request answers errors as `{ "error": "<message>" }` — the
| shape the React client reads. Validation adds `errors` per field.
| See docs/superpowers/specs/2026-12-22-laravel-api-migration.md.
|
*/

it('renders an upstream api failure as 502 with the public message', function () {
    Route::get('/api/_t/upstream', fn () => throw new UpstreamApiException('Failed to fetch from Comic Vine'));

    $this->getJson('/api/_t/upstream')
        ->assertStatus(502)
        ->assertExactJson(['error' => 'Failed to fetch from Comic Vine']);
});

it('renders an upstream failure as json even without the json accept header', function () {
    Route::get('/api/_t/upstream-plain', fn () => throw new UpstreamApiException('Failed to fetch from Marvel API'));

    $this->get('/api/_t/upstream-plain')
        ->assertStatus(502)
        ->assertExactJson(['error' => 'Failed to fetch from Marvel API']);
});

it('renders a missing upstream key as 503', function () {
    Route::get('/api/_t/not-configured', fn () => throw new UpstreamNotConfiguredException('Marvel API keys not configured'));

    $this->getJson('/api/_t/not-configured')
        ->assertStatus(503)
        ->assertExactJson(['error' => 'Marvel API keys not configured']);
});

it('renders an upstream rate limit as 429', function () {
    Route::get('/api/_t/rate-limited', fn () => throw new UpstreamRateLimitedException('Google Books rate limit exceeded. Set GOOGLE_BOOKS_API_KEY in .env to increase quota.'));

    $this->getJson('/api/_t/rate-limited')
        ->assertStatus(429)
        ->assertExactJson(['error' => 'Google Books rate limit exceeded. Set GOOGLE_BOOKS_API_KEY in .env to increase quota.']);
});

it('renders unauthenticated api requests as 401 json', function () {
    Route::get('/api/_t/auth', fn () => throw new AuthenticationException('Unauthenticated'));

    $this->getJson('/api/_t/auth')
        ->assertStatus(401)
        ->assertExactJson(['error' => 'Unauthenticated']);
});

it('renders a model not found as 404 "Not found"', function () {
    Route::get('/api/_t/model', fn () => throw (new ModelNotFoundException)->setModel('App\\Models\\TrackedItem', 1));

    $this->getJson('/api/_t/model')
        ->assertStatus(404)
        ->assertExactJson(['error' => 'Not found']);
});

it('renders a 404 with the controller message when one is supplied', function () {
    Route::get('/api/_t/not-found-custom', fn () => throw new NotFoundHttpException('Volume not found'));

    $this->getJson('/api/_t/not-found-custom')
        ->assertStatus(404)
        ->assertExactJson(['error' => 'Volume not found']);
});

it('renders a bare 404 as "Not found"', function () {
    Route::get('/api/_t/not-found', fn () => throw new NotFoundHttpException);

    $this->getJson('/api/_t/not-found')
        ->assertStatus(404)
        ->assertExactJson(['error' => 'Not found']);
});

it('renders validation failures as 422 with the first message and field errors', function () {
    Route::get('/api/_t/validation', fn () => throw ValidationException::withMessages([
        'email' => ['The email field is required.', 'The email format is invalid.'],
    ]));

    $this->getJson('/api/_t/validation')
        ->assertStatus(422)
        ->assertExactJson([
            'error' => 'The email field is required.',
            'errors' => [
                'email' => ['The email field is required.', 'The email format is invalid.'],
            ],
        ]);
});

it('renders any other failure as 500 "Server error" with no details', function () {
    Route::get('/api/_t/boom', fn () => throw new Exception('secret stack details'));

    $this->getJson('/api/_t/boom')
        ->assertStatus(500)
        ->assertExactJson(['error' => 'Server error']);
});

it('hides exception details on 500 even when debug is on', function () {
    config(['app.debug' => true]);
    Route::get('/api/_t/boom-debug', fn () => throw new RuntimeException('boom'));

    $this->getJson('/api/_t/boom-debug')
        ->assertStatus(500)
        ->assertExactJson(['error' => 'Server error']);
});

it('keeps the status of other http errors instead of turning them into 500', function (string $path, Closure $throw, int $status) {
    Route::get($path, $throw);

    $this->getJson($path)
        ->assertStatus($status)
        ->assertJsonStructure(['error'])
        ->assertJsonMissing(['error' => 'Server error']);
})->with([
    'forbidden' => ['/api/_t/forbidden', fn () => throw new AuthorizationException('This action is unauthorized.'), 403],
    'csrf mismatch' => ['/api/_t/csrf', fn () => throw new TokenMismatchException('CSRF token mismatch.'), 419],
    'too many requests' => ['/api/_t/throttled', fn () => throw new ThrottleRequestsException('Too Many Attempts.'), 429],
]);

it('answers a wrong http method with 405 json', function () {
    Route::get('/api/_t/only-get', fn () => ['ok' => true]);

    $this->postJson('/api/_t/only-get')
        ->assertStatus(405)
        ->assertJsonStructure(['error']);
});

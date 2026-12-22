<?php

use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;

/*
|--------------------------------------------------------------------------
| Sanctum SPA auth (JSON)
|--------------------------------------------------------------------------
|
| Covers the Breeze API stack endpoints the SPA consumes: CSRF cookie,
| register, login, logout, /api/user, password reset. The 401/422 JSON
| `{error}` bodies come from T1c's exception layer; until then we assert
| statuses only (per the ticket).
|
*/

test('issues the csrf cookie', function () {
    $response = $this->withHeader('Referer', 'http://localhost:3000')
        ->getJson('/sanctum/csrf-cookie');

    $response->assertNoContent();
    $response->assertCookie('XSRF-TOKEN');
});

test('registers and returns the user', function () {
    $response = $this->withHeader('Referer', 'http://localhost:3000')
        ->postJson('/register', [
            'name' => 'Test User',
            'email' => 'test@example.com',
            'password' => 'password',
            'password_confirmation' => 'password',
        ]);

    $response->assertCreated();
    $response->assertJsonPath('name', 'Test User');
    $response->assertJsonPath('email', 'test@example.com');

    $this->assertDatabaseHas('users', ['email' => 'test@example.com']);
    $this->assertAuthenticated();
});

test('logs in with valid credentials', function () {
    $user = User::factory()->create();

    $response = $this->withHeader('Referer', 'http://localhost:3000')
        ->postJson('/login', [
            'email' => $user->email,
            'password' => 'password',
        ]);

    $response->assertNoContent();
    $this->assertAuthenticatedAs($user);

    $this->withHeader('Referer', 'http://localhost:3000')
        ->getJson('/api/user')
        ->assertOk()
        ->assertJsonPath('email', $user->email);
});

test('rejects bad credentials', function () {
    $user = User::factory()->create();

    $response = $this->withHeader('Referer', 'http://localhost:3000')
        ->postJson('/login', [
            'email' => $user->email,
            'password' => 'wrong-password',
        ]);

    // T1c will assert the `{error}` body; for now the status is what matters.
    $response->assertStatus(422);
    $this->assertGuest();
});

test('returns 401 json for guests on /api/user', function () {
    $response = $this->withHeader('Referer', 'http://localhost:3000')
        ->getJson('/api/user');

    // T1c will assert the `{error: "Unauthenticated"}` body.
    $response->assertStatus(401);
});

test('logs out', function () {
    $user = User::factory()->create();

    $this->withHeader('Referer', 'http://localhost:3000')
        ->postJson('/login', [
            'email' => $user->email,
            'password' => 'password',
        ])->assertNoContent();

    $this->withHeader('Referer', 'http://localhost:3000')
        ->postJson('/logout')
        ->assertNoContent();

    $this->assertGuest();

    $this->withHeader('Referer', 'http://localhost:3000')
        ->getJson('/api/user')
        ->assertStatus(401);
});

test('sends a password reset link', function () {
    $user = User::factory()->create();

    $response = $this->withHeader('Referer', 'http://localhost:3000')
        ->postJson('/forgot-password', ['email' => $user->email]);

    $response->assertOk();
    $response->assertJsonStructure(['status']);
});

test('rejects resetting the password with an invalid token', function () {
    $user = User::factory()->create();

    $response = $this->withHeader('Referer', 'http://localhost:3000')
        ->postJson('/reset-password', [
            'token' => 'invalid-token',
            'email' => $user->email,
            'password' => 'new-password',
            'password_confirmation' => 'new-password',
        ]);

    // T1c's exception layer renders the 422 `{error}` body.
    $response->assertStatus(422);
});

test('resets the password with a valid token', function () {
    Notification::fake();
    $user = User::factory()->create();

    $this->withHeader('Referer', 'http://localhost:3000')
        ->postJson('/forgot-password', ['email' => $user->email])
        ->assertOk();

    Notification::assertSentTo($user, ResetPassword::class, function ($notification) use ($user) {
        config(['app.frontend_url' => 'https://comics.example']);
        expect($notification->toMail($user)->actionUrl)->toStartWith('https://comics.example/reset-password/');

        $this->withHeader('Referer', 'http://localhost:3000')
            ->postJson('/reset-password', [
                'token' => $notification->token,
                'email' => $user->email,
                'password' => 'new-password-123',
                'password_confirmation' => 'new-password-123',
            ])
            ->assertOk()
            ->assertJsonStructure(['status']);

        expect(Hash::check('new-password-123', $user->fresh()->password))->toBeTrue();

        return true;
    });
});

test('returns the shared error body for guests on /api/user', function () {
    $this->withHeader('Referer', 'http://localhost:3000')
        ->getJson('/api/user')
        ->assertStatus(401)
        ->assertExactJson(['error' => 'Unauthenticated']);
});

test('guests get 401 json on api routes even without a json accept header', function () {
    $this->get('/api/user')
        ->assertStatus(401)
        ->assertExactJson(['error' => 'Unauthenticated']);
});

test('the session check returns a null user for guests with 200', function () {
    $this->getJson('/api/session')
        ->assertOk()
        ->assertExactJson(['user' => null]);
});

test('the session check returns the signed-in user', function () {
    $user = User::factory()->create();

    $this->actingAs($user, 'sanctum')
        ->getJson('/api/session')
        ->assertOk()
        ->assertJsonPath('user.id', $user->id)
        ->assertJsonPath('user.email', $user->email)
        ->assertJsonMissingPath('user.password');
});

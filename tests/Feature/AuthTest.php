<?php

use App\Models\User;
use Illuminate\Support\Facades\Hash;

test('a user can register and gets a token', function () {
    $response = $this->postJson('/api/auth/register', [
        'name' => 'Sam',
        'email' => 'sam@example.com',
        'password' => 'secret123',
        'password_confirmation' => 'secret123',
    ]);

    $response->assertCreated()
        ->assertJsonStructure(['access_token', 'token_type', 'expires_in', 'user' => ['id', 'name', 'email', 'role']])
        ->assertJsonPath('user.role', 'user');

    // Password must be stored hashed, never as plain text
    $user = User::where('email', 'sam@example.com')->first();
    expect($user->password)->not->toBe('secret123');
    expect(Hash::check('secret123', $user->password))->toBeTrue();
});

test('register fails with a duplicate email', function () {
    User::factory()->create(['email' => 'sam@example.com']);

    $this->postJson('/api/auth/register', [
        'name' => 'Sam',
        'email' => 'sam@example.com',
        'password' => 'secret123',
        'password_confirmation' => 'secret123',
    ])->assertStatus(422)->assertJsonValidationErrors('email');
});

test('register cannot make you an admin', function () {
    $this->postJson('/api/auth/register', [
        'name' => 'Sneaky',
        'email' => 'sneaky@example.com',
        'password' => 'secret123',
        'password_confirmation' => 'secret123',
        'role_id' => 999,
        'role' => 'admin',
    ])->assertCreated()->assertJsonPath('user.role', 'user');
});

test('login fails with a wrong password', function () {
    User::factory()->create(['email' => 'sam@example.com']);

    $this->postJson('/api/auth/login', ['email' => 'sam@example.com', 'password' => 'wrong'])
        ->assertUnauthorized();
});

test('login works with the right password', function () {
    User::factory()->create(['email' => 'sam@example.com']);

    $this->postJson('/api/auth/login', ['email' => 'sam@example.com', 'password' => 'password'])
        ->assertOk()
        ->assertJsonStructure(['access_token', 'user']);
});

test('me needs a token', function () {
    $this->getJson('/api/auth/me')->assertUnauthorized();
});

test('me returns the logged in user', function () {
    $user = User::factory()->create();
    $token = auth('api')->login($user);

    $this->withToken($token)->getJson('/api/auth/me')
        ->assertOk()
        ->assertJsonPath('email', $user->email)
        ->assertJsonPath('role', 'user');
});

test('token carries the role claim', function () {
    $user = User::factory()->admin()->create();
    $token = auth('api')->login($user);

    $payload = auth('api')->setToken($token)->getPayload();
    expect($payload->get('role'))->toBe('admin');
});

test('after logout the old token stops working', function () {
    $user = User::factory()->create();
    $token = auth('api')->login($user);

    $this->withToken($token)->postJson('/api/auth/logout')->assertOk();

    resetAuth();

    $this->withToken($token)->getJson('/api/auth/me')->assertUnauthorized();
});

test('refresh gives a new token and the old one is rejected', function () {
    $user = User::factory()->create();
    $oldToken = auth('api')->login($user);

    $newToken = $this->withToken($oldToken)->postJson('/api/auth/refresh')
        ->assertOk()
        ->json('access_token');

    expect($newToken)->not->toBe($oldToken);

    resetAuth();
    $this->withToken($oldToken)->getJson('/api/auth/me')->assertUnauthorized();

    resetAuth();
    $this->withToken($newToken)->getJson('/api/auth/me')->assertOk();
});

test('refresh with a garbage token is rejected', function () {
    $this->withToken('not-a-real-token')->postJson('/api/auth/refresh')->assertUnauthorized();
});

test('a request without the json accept header still gets a 401, not a redirect', function () {
    $this->get('/api/tasks')->assertUnauthorized();
});

test('login is rate limited to stop password guessing', function () {
    User::factory()->create(['email' => 'sam@example.com']);

    for ($i = 0; $i < 5; $i++) {
        $this->postJson('/api/auth/login', ['email' => 'sam@example.com', 'password' => 'wrong'])->assertUnauthorized();
    }

    $this->postJson('/api/auth/login', ['email' => 'sam@example.com', 'password' => 'wrong'])->assertStatus(429);
});

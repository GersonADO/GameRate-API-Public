<?php

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Hash;

pest()->use(DatabaseTransactions::class);

test('registers a user and returns their token with 201', function (): void {
    $payload = [
        'name' => 'Estudiante GameRate',
        'email' => 'registro@gamerate.example',
        'password' => 'GameRate123!',
        'password_confirmation' => 'GameRate123!',
    ];

    $response = $this->postJson(route('auth.register'), $payload);

    $response->assertCreated()
        ->assertJsonStructure([
            'token',
            'user' => ['id', 'name', 'email', 'email_verified_at', 'role'],
        ])
        ->assertJsonPath('token', fn (mixed $token): bool => is_string($token) && $token !== '')
        ->assertJsonPath('user.name', $payload['name'])
        ->assertJsonPath('user.email', $payload['email'])
        ->assertJsonPath('user.email_verified_at', null)
        ->assertJsonPath('user.role', 'user');

    $this->assertDatabaseHas('users', [
        'name' => $payload['name'],
        'email' => $payload['email'],
        'role' => 'user',
    ]);

    $user = User::where('email', $payload['email'])->firstOrFail();

    $response->assertJsonPath('user.id', $user->id);
    expect(Hash::check($payload['password'], $user->password))->toBeTrue();
    expect($user->tokens()->count())->toBe(1);
});

test('returns 422 without creating a user when registration includes role', function (?string $role): void {
    $userCount = User::count();
    $payload = [
        'name' => 'Registro con rol rechazado',
        'email' => 'rol-rechazado@gamerate.example',
        'password' => 'GameRate123!',
        'password_confirmation' => 'GameRate123!',
        'role' => $role,
    ];

    $response = $this->postJson(route('auth.register'), $payload);

    $response->assertUnprocessable()
        ->assertJsonValidationErrors(['role']);

    $this->assertDatabaseCount('users', $userCount);
})->with([
    'user' => ['user'],
    'admin' => ['admin'],
    'moderator' => ['moderator'],
    'null' => [null],
]);

test('logs in a registered user with valid credentials and returns 200', function (): void {
    $password = 'GameRate123!';
    $user = User::factory()->create(['password' => $password]);

    $response = $this->postJson(route('auth.login'), [
        'email' => $user->email,
        'password' => $password,
    ]);

    $response->assertOk()
        ->assertJsonStructure([
            'token',
            'user' => ['id', 'name', 'email', 'email_verified_at', 'role'],
        ])
        ->assertJsonPath('token', fn (mixed $token): bool => is_string($token) && $token !== '')
        ->assertJsonPath('user.id', $user->id)
        ->assertJsonPath('user.name', $user->name)
        ->assertJsonPath('user.email', $user->email)
        ->assertJsonPath('user.role', $user->role);

    expect($user->tokens()->count())->toBe(1);
});

test('returns the authenticated user with 200 for a valid bearer token', function (): void {
    $user = User::factory()->unverified()->create();
    $token = $user->createToken('user-endpoint-test')->plainTextToken;
    $tokenCount = $user->tokens()->count();

    $response = $this->getJson(route('auth.user'), [
        'Authorization' => 'Bearer '.$token,
    ]);

    $response->assertOk()
        ->assertExactJson([
            'user' => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'email_verified_at' => null,
                'role' => $user->role,
            ],
        ]);

    expect($user->tokens()->count())->toBe($tokenCount);
});

test('returns 401 when requesting the authenticated user without a token', function (): void {
    $response = $this->getJson(route('auth.user'));

    $response->assertUnauthorized();
});

test('returns 401 when requesting the authenticated user with an invalid token', function (): void {
    $response = $this->getJson(route('auth.user'), [
        'Authorization' => 'Bearer invalid-test-token',
    ]);

    $response->assertUnauthorized();
});

test('logs out with the existing JSON contract and revokes only the current bearer token', function (): void {
    $user = User::factory()->create();
    $token = $user->createToken('logout-test');
    $otherToken = $user->createToken('other-device');

    $this->postJson(route('auth.logout'), [], ['Authorization' => 'Bearer '.$token->plainTextToken])
        ->assertOk()->assertExactJson(['message' => 'Logged out']);

    $this->assertModelMissing($token->accessToken);
    $this->assertModelExists($otherToken->accessToken);
});

<?php

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Laravel\Sanctum\Sanctum;

pest()->use(DatabaseTransactions::class);

test('allows an administrator to assign and remove the moderator role with 200', function (string $initialRole, string $newRole): void {
    $this->freezeTime();
    $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);
    $user = User::factory()->create(['role' => $initialRole]);
    $adminAttributes = $admin->fresh()->getAttributes();
    $expectedAttributes = $user->fresh()->getAttributes();
    $expectedAttributes['role'] = $newRole;
    Sanctum::actingAs($admin);

    $response = $this->patchJson(route('users.role.update', $user), ['role' => $newRole]);

    $response->assertOk()
        ->assertExactJsonStructure(['id', 'name', 'email', 'email_verified_at', 'role'])
        ->assertJsonPath('id', $user->id)
        ->assertJsonPath('name', $user->name)
        ->assertJsonPath('email', $user->email)
        ->assertJsonPath('role', $newRole);

    expect($user->fresh()->getAttributes())->toBe($expectedAttributes);
    $this->assertDatabaseHas('users', $adminAttributes);
})->with([
    'assign moderator' => [User::ROLE_USER, User::ROLE_MODERATOR],
    'remove moderator' => [User::ROLE_MODERATOR, User::ROLE_USER],
]);

test('returns 403 without changing users when a nonadministrator changes another user role', function (string $actorRole): void {
    $actor = User::factory()->create(['role' => $actorRole]);
    $user = User::factory()->create();
    $actorAttributes = $actor->fresh()->getAttributes();
    $userAttributes = $user->fresh()->getAttributes();
    Sanctum::actingAs($actor);

    $response = $this->patchJson(route('users.role.update', $user), ['role' => User::ROLE_MODERATOR]);

    $response->assertForbidden();
    $this->assertDatabaseHas('users', $actorAttributes);
    $this->assertDatabaseHas('users', $userAttributes);
})->with([
    'user' => [User::ROLE_USER],
    'moderator' => [User::ROLE_MODERATOR],
]);

test('returns 403 when a user or moderator tries to promote themselves', function (string $initialRole, string $newRole): void {
    $user = User::factory()->create(['role' => $initialRole]);
    $originalAttributes = $user->fresh()->getAttributes();
    Sanctum::actingAs($user);

    $response = $this->patchJson(route('users.role.update', $user), ['role' => $newRole]);

    $response->assertForbidden();
    $this->assertDatabaseHas('users', $originalAttributes);
})->with([
    'user to moderator' => [User::ROLE_USER, User::ROLE_MODERATOR],
    'moderator to admin' => [User::ROLE_MODERATOR, User::ROLE_ADMIN],
]);

test('returns 403 when the administrator tries to change their own role', function (string $newRole): void {
    $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);
    $originalAttributes = $admin->fresh()->getAttributes();
    Sanctum::actingAs($admin);

    $response = $this->patchJson(route('users.role.update', $admin), ['role' => $newRole]);

    $response->assertForbidden();
    $this->assertDatabaseHas('users', $originalAttributes);
})->with([
    'user' => [User::ROLE_USER],
    'moderator' => [User::ROLE_MODERATOR],
]);

test('returns 401 without changing the user role when authentication is missing', function (): void {
    $user = User::factory()->create();
    $originalAttributes = $user->fresh()->getAttributes();

    $response = $this->patchJson(route('users.role.update', $user), ['role' => User::ROLE_MODERATOR]);

    $response->assertUnauthorized();
    $this->assertDatabaseHas('users', $originalAttributes);
});

test('returns 422 without changing users when an administrator submits an invalid or missing role', function (array $payload): void {
    $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);
    $user = User::factory()->create();
    $adminAttributes = $admin->fresh()->getAttributes();
    $userAttributes = $user->fresh()->getAttributes();
    Sanctum::actingAs($admin);

    $response = $this->patchJson(route('users.role.update', $user), $payload);

    $response->assertUnprocessable()
        ->assertJsonValidationErrors(['role']);

    $this->assertDatabaseHas('users', $adminAttributes);
    $this->assertDatabaseHas('users', $userAttributes);
})->with([
    'admin' => [['role' => User::ROLE_ADMIN]],
    'unknown role' => [['role' => 'invalid-role']],
    'missing' => [[]],
    'null' => [['role' => null]],
    'empty string' => [['role' => '']],
    'number' => [['role' => 7]],
    'array' => [['role' => [User::ROLE_MODERATOR]]],
]);

test('only updates the role when the request includes other user fields', function (): void {
    $this->freezeTime();
    $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);
    $user = User::factory()->create();
    $expectedAttributes = $user->fresh()->getAttributes();
    $expectedAttributes['role'] = User::ROLE_MODERATOR;
    Sanctum::actingAs($admin);

    $response = $this->patchJson(route('users.role.update', $user), [
        'role' => User::ROLE_MODERATOR,
        'name' => 'Nombre que no debe guardarse',
        'email' => 'ignorado@gamerate.example',
        'password' => 'ClaveTemporalIgnorada123!',
        'email_verified_at' => null,
        'remember_token' => 'valor-ignorado',
    ]);

    $response->assertOk()
        ->assertJsonPath('role', User::ROLE_MODERATOR);

    expect($user->fresh()->getAttributes())->toBe($expectedAttributes);
});

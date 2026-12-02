<?php

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;

pest()->use(DatabaseTransactions::class);

test('assigns an existing user as the only administrator without changing other attributes', function (): void {
    $this->freezeTime();
    $user = User::factory()->create();
    $otherUser = User::factory()->create();
    $expectedAttributes = $user->fresh()->getAttributes();
    $expectedAttributes['role'] = User::ROLE_ADMIN;
    $otherUserAttributes = $otherUser->fresh()->getAttributes();
    $userCount = User::count();

    $this->artisan('users:assign-principal-admin', ['user' => $user->id])
        ->expectsOutput('Administrador principal asignado al usuario '.$user->id.'.')
        ->assertExitCode(0);

    expect($user->fresh()->getAttributes())->toBe($expectedAttributes);
    expect($otherUser->fresh()->getAttributes())->toBe($otherUserAttributes);
    expect(User::where('role', User::ROLE_ADMIN)->count())->toBe(1);
    $this->assertDatabaseCount('users', $userCount);
});

test('leaves the same administrator unchanged when the command runs again', function (): void {
    $this->freezeTime();
    $user = User::factory()->create();
    $this->artisan('users:assign-principal-admin', ['user' => $user->id])
        ->expectsOutput('Administrador principal asignado al usuario '.$user->id.'.')
        ->assertExitCode(0);
    $originalAttributes = $user->fresh()->getAttributes();
    $userCount = User::count();
    $this->travel(1)->minutes();

    $this->artisan('users:assign-principal-admin', ['user' => $user->id])
        ->expectsOutput('Este usuario ya es el administrador principal. No se realizaron cambios.')
        ->assertExitCode(0);

    expect($user->fresh()->getAttributes())->toBe($originalAttributes);
    expect(User::where('role', User::ROLE_ADMIN)->count())->toBe(1);
    $this->assertDatabaseCount('users', $userCount);
});

test('rejects assigning a second administrator without modifying either user', function (): void {
    $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);
    $candidate = User::factory()->create();
    $adminAttributes = $admin->fresh()->getAttributes();
    $candidateAttributes = $candidate->fresh()->getAttributes();
    $userCount = User::count();

    $this->artisan('users:assign-principal-admin', ['user' => $candidate->id])
        ->expectsOutput('Ya existe otro administrador principal. No se realizaron cambios.')
        ->assertExitCode(1);

    expect($admin->fresh()->getAttributes())->toBe($adminAttributes);
    expect($candidate->fresh()->getAttributes())->toBe($candidateAttributes);
    expect(User::where('role', User::ROLE_ADMIN)->count())->toBe(1);
    $this->assertDatabaseCount('users', $userCount);
});

test('rejects a nonexistent user ID without creating or modifying users', function (): void {
    $user = User::factory()->create();
    $originalAttributes = $user->fresh()->getAttributes();
    $missingUserId = User::max('id') + 1;
    $userCount = User::count();

    $this->artisan('users:assign-principal-admin', ['user' => $missingUserId])
        ->expectsOutput('No existe un usuario con ese ID.')
        ->assertExitCode(1);

    expect($user->fresh()->getAttributes())->toBe($originalAttributes);
    expect(User::where('role', User::ROLE_ADMIN)->count())->toBe(0);
    $this->assertDatabaseCount('users', $userCount);
});

test('rejects an invalid user ID without modifying users', function (string $invalidUserId): void {
    $user = User::factory()->create();
    $originalAttributes = $user->fresh()->getAttributes();
    $userCount = User::count();

    $this->artisan('users:assign-principal-admin', ['user' => $invalidUserId])
        ->expectsOutput('El ID debe ser un número entero positivo.')
        ->assertExitCode(1);

    expect($user->fresh()->getAttributes())->toBe($originalAttributes);
    $this->assertDatabaseCount('users', $userCount);
})->with([
    'zero' => ['0'],
    'nonnumeric' => ['abc'],
]);

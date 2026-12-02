<?php

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;

pest()->use(DatabaseTransactions::class);

test('assigns the user role to a new user before saving', function (): void {
    $user = new User;

    expect($user->role)->toBe('user');
});

test('persists a new user with the user role without reloading the model', function (): void {
    $user = User::factory()->create();

    expect($user->role)->toBe('user');
    $this->assertDatabaseHas('users', [
        'id' => $user->id,
        'role' => 'user',
    ]);
});

test('identifies admin and moderator roles correctly', function (string $role, bool $isAdmin, bool $isModerator): void {
    $user = new User;
    $user->role = $role;

    expect($user->isAdmin())->toBe($isAdmin);
    expect($user->isModerator())->toBe($isModerator);
})->with([
    'admin' => ['admin', true, false],
    'moderator' => ['moderator', false, true],
    'user' => ['user', false, false],
]);

test('does not change the role through ordinary mass assignment', function (string $role): void {
    $user = User::factory()->create();

    $user->update([
        'name' => 'Nombre actualizado',
        'role' => $role,
    ]);

    expect($user->role)->toBe('user');
    $this->assertDatabaseHas('users', [
        'id' => $user->id,
        'name' => 'Nombre actualizado',
        'role' => 'user',
    ]);
})->with([
    'admin' => ['admin'],
    'moderator' => ['moderator'],
]);

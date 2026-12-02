<?php

use App\Models\Game;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Laravel\Sanctum\Sanctum;

pest()->use(DatabaseTransactions::class);

dataset('game catalog write routes', [
    'create' => ['POST', 'games.store'],
    'update with PUT' => ['PUT', 'games.update'],
    'update with PATCH' => ['PATCH', 'games.update'],
    'update with POST' => ['POST', 'games.update'],
    'delete' => ['DELETE', 'games.destroy'],
]);

test('allows visitors to consult games', function (string $routeName): void {
    $game = Game::create(['name' => 'Juego temporal público']);
    $parameters = $routeName === 'games.index' ? [] : ['game' => $game];

    $response = $this->getJson(route($routeName, $parameters));

    $response->assertOk()
        ->assertJsonFragment(['id' => $game->id, 'name' => $game->name]);
})->with([
    'list' => ['games.index'],
    'detail' => ['games.show'],
]);

test('returns 401 without changing games when a visitor writes to the catalog', function (string $method, string $routeName): void {
    $game = Game::create(['name' => 'Juego temporal original']);
    $originalAttributes = $game->fresh()->getAttributes();
    $gameCount = Game::count();
    $parameters = $routeName === 'games.store' ? [] : ['game' => $game];

    $response = $this->json($method, route($routeName, $parameters), [
        'name' => 'Cambio no autorizado',
    ]);

    $response->assertUnauthorized();
    $this->assertDatabaseHas('games', $originalAttributes);
    $this->assertDatabaseCount('games', $gameCount);
})->with('game catalog write routes');

test('returns 403 without changing games when a normal user writes to the catalog', function (string $method, string $routeName): void {
    $user = User::factory()->create();
    $game = Game::create(['name' => 'Juego temporal original']);
    $originalAttributes = $game->fresh()->getAttributes();
    $gameCount = Game::count();
    $parameters = $routeName === 'games.store' ? [] : ['game' => $game];
    Sanctum::actingAs($user);

    $response = $this->json($method, route($routeName, $parameters), [
        'name' => 'Cambio no autorizado',
    ]);

    $response->assertForbidden();
    $this->assertDatabaseHas('games', $originalAttributes);
    $this->assertDatabaseCount('games', $gameCount);
})->with('game catalog write routes');

test('allows administrators and moderators to create games with 201', function (string $role): void {
    $user = User::factory()->create(['role' => $role]);
    $payload = ['name' => 'Juego temporal creado'];
    Sanctum::actingAs($user);

    $response = $this->postJson(route('games.store'), $payload);

    $response->assertCreated()
        ->assertJsonStructure(['id'])
        ->assertJsonPath('name', $payload['name']);

    $this->assertDatabaseHas('games', [
        'id' => $response->json('id'),
        'name' => $payload['name'],
    ]);
})->with([
    'admin' => [User::ROLE_ADMIN],
    'moderator' => [User::ROLE_MODERATOR],
]);

test('allows administrators and moderators to update games with 200', function (string $role, string $method): void {
    $user = User::factory()->create(['role' => $role]);
    $game = Game::create(['name' => 'Juego temporal original']);
    $payload = [
        'name' => 'Juego temporal actualizado',
        'description' => 'Descripción actualizada.',
    ];
    Sanctum::actingAs($user);

    $response = $this->json($method, route('games.update', $game), $payload);

    $response->assertOk()
        ->assertJsonPath('id', $game->id)
        ->assertJsonPath('name', $payload['name'])
        ->assertJsonPath('description', $payload['description']);

    $this->assertDatabaseHas('games', [
        'id' => $game->id,
        'name' => $payload['name'],
        'description' => $payload['description'],
    ]);
})->with([
    'admin' => [User::ROLE_ADMIN],
    'moderator' => [User::ROLE_MODERATOR],
])->with([
    'PUT' => ['PUT'],
    'PATCH' => ['PATCH'],
    'POST' => ['POST'],
]);

test('returns 403 without deleting or modifying a game when a moderator tries to delete it', function (): void {
    $user = User::factory()->create(['role' => User::ROLE_MODERATOR]);
    $game = Game::create(['name' => 'Juego temporal protegido']);
    $originalAttributes = $game->fresh()->getAttributes();
    $gameCount = Game::count();
    Sanctum::actingAs($user);

    $response = $this->deleteJson(route('games.destroy', $game));

    $response->assertForbidden();
    $this->assertDatabaseHas('games', $originalAttributes);
    $this->assertDatabaseCount('games', $gameCount);
});

test('allows an administrator to delete a game with 204', function (): void {
    $user = User::factory()->create(['role' => User::ROLE_ADMIN]);
    $game = Game::create(['name' => 'Juego temporal para eliminar']);
    Sanctum::actingAs($user);

    $response = $this->deleteJson(route('games.destroy', $game));

    $response->assertNoContent();
    $this->assertModelMissing($game);
});

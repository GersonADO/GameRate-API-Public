<?php

use App\Models\Game;
use App\Models\Genre;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Laravel\Sanctum\Sanctum;

pest()->use(DatabaseTransactions::class);

dataset('genre catalog write routes', [
    'create' => ['POST', 'genres.store'],
    'update with PUT' => ['PUT', 'genres.update'],
    'update with PATCH' => ['PATCH', 'genres.update'],
    'update with POST' => ['POST', 'genres.update'],
    'delete' => ['DELETE', 'genres.destroy'],
]);

test('allows visitors to consult genres', function (string $routeName): void {
    $genre = Genre::create(['name' => 'Género temporal público', 'slug' => 'genero-temporal-publico']);
    $parameters = $routeName === 'genres.index' ? [] : ['genre' => $genre];

    $response = $this->getJson(route($routeName, $parameters));

    $response->assertOk()
        ->assertJsonFragment(['id' => $genre->id, 'name' => $genre->name, 'slug' => $genre->slug]);
})->with([
    'list' => ['genres.index'],
    'detail' => ['genres.show'],
]);

test('returns 401 without changing genres when a visitor writes to the catalog', function (string $method, string $routeName): void {
    $genre = Genre::create(['name' => 'Género temporal original', 'slug' => 'genero-temporal-original']);
    $originalAttributes = $genre->fresh()->getAttributes();
    $genreCount = Genre::count();
    $parameters = $routeName === 'genres.store' ? [] : ['genre' => $genre];

    $response = $this->json($method, route($routeName, $parameters), [
        'name' => 'Cambio no autorizado',
        'slug' => 'cambio-no-autorizado',
    ]);

    $response->assertUnauthorized();
    $this->assertDatabaseHas('genres', $originalAttributes);
    $this->assertDatabaseCount('genres', $genreCount);
})->with('genre catalog write routes');

test('returns 403 without changing genres when a normal user writes to the catalog', function (string $method, string $routeName): void {
    $user = User::factory()->create();
    $genre = Genre::create(['name' => 'Género temporal original', 'slug' => 'genero-temporal-original']);
    $originalAttributes = $genre->fresh()->getAttributes();
    $genreCount = Genre::count();
    $parameters = $routeName === 'genres.store' ? [] : ['genre' => $genre];
    Sanctum::actingAs($user);

    $response = $this->json($method, route($routeName, $parameters), [
        'name' => 'Cambio no autorizado',
        'slug' => 'cambio-no-autorizado',
    ]);

    $response->assertForbidden();
    $this->assertDatabaseHas('genres', $originalAttributes);
    $this->assertDatabaseCount('genres', $genreCount);
})->with('genre catalog write routes');

test('allows administrators and moderators to create genres with 201', function (string $role): void {
    $user = User::factory()->create(['role' => $role]);
    $payload = ['name' => 'Género temporal creado', 'slug' => 'genero-temporal-creado'];
    Sanctum::actingAs($user);

    $response = $this->postJson(route('genres.store'), $payload);

    $response->assertCreated()
        ->assertJsonStructure(['id'])
        ->assertJsonPath('name', $payload['name'])
        ->assertJsonPath('slug', $payload['slug']);

    $this->assertDatabaseHas('genres', [
        'id' => $response->json('id'),
        'name' => $payload['name'],
        'slug' => $payload['slug'],
    ]);
})->with([
    'admin' => [User::ROLE_ADMIN],
    'moderator' => [User::ROLE_MODERATOR],
]);

test('allows administrators and moderators to update genres with 200', function (string $role, string $method): void {
    $user = User::factory()->create(['role' => $role]);
    $genre = Genre::create(['name' => 'Género temporal original', 'slug' => 'genero-temporal-original']);
    $payload = [
        'name' => 'Género temporal actualizado',
        'slug' => 'genero-temporal-actualizado',
        'description' => 'Descripción actualizada.',
    ];
    Sanctum::actingAs($user);

    $response = $this->json($method, route('genres.update', $genre), $payload);

    $response->assertOk()
        ->assertJsonPath('id', $genre->id)
        ->assertJsonPath('name', $payload['name'])
        ->assertJsonPath('slug', $payload['slug'])
        ->assertJsonPath('description', $payload['description']);

    $this->assertDatabaseHas('genres', [
        'id' => $genre->id,
        'name' => $payload['name'],
        'slug' => $payload['slug'],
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

test('returns 403 without deleting or modifying a genre when a moderator tries to delete it', function (): void {
    $user = User::factory()->create(['role' => User::ROLE_MODERATOR]);
    $genre = Genre::create(['name' => 'Género temporal protegido', 'slug' => 'genero-temporal-protegido']);
    $originalAttributes = $genre->fresh()->getAttributes();
    $genreCount = Genre::count();
    Sanctum::actingAs($user);

    $response = $this->deleteJson(route('genres.destroy', $genre));

    $response->assertForbidden();
    $this->assertDatabaseHas('genres', $originalAttributes);
    $this->assertDatabaseCount('genres', $genreCount);
});

test('allows an administrator to delete an unassociated genre with 204', function (): void {
    $user = User::factory()->create(['role' => User::ROLE_ADMIN]);
    $genre = Genre::create(['name' => 'Género temporal para eliminar', 'slug' => 'genero-temporal-para-eliminar']);
    Sanctum::actingAs($user);

    $response = $this->deleteJson(route('genres.destroy', $genre));

    $response->assertNoContent();
    $this->assertModelMissing($genre);
});

test('returns 409 without changing data when an administrator deletes a genre associated with a game', function (): void {
    $user = User::factory()->create(['role' => User::ROLE_ADMIN]);
    $genre = Genre::create(['name' => 'Género temporal asociado', 'slug' => 'genero-temporal-asociado']);
    $game = Game::create(['name' => 'Juego temporal con género']);
    $genre->games()->attach($game->id);
    $genreAttributes = $genre->fresh()->getAttributes();
    $gameAttributes = $game->fresh()->getAttributes();
    $genreCount = Genre::count();
    Sanctum::actingAs($user);

    $response = $this->deleteJson(route('genres.destroy', $genre));

    $response->assertConflict()
        ->assertExactJson([
            'message' => 'This genre is associated with one or more games and cannot be deleted.',
        ]);

    $this->assertDatabaseHas('genres', $genreAttributes);
    $this->assertDatabaseCount('genres', $genreCount);
    $this->assertDatabaseHas('games', $gameAttributes);
    $this->assertDatabaseHas('game_genre', [
        'game_id' => $game->id,
        'genre_id' => $genre->id,
    ]);
});

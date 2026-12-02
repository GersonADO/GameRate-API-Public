<?php

use App\Models\Game;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Laravel\Sanctum\Sanctum;

pest()->use(DatabaseTransactions::class);

test('adds a game to the authenticated user favorites with 201', function (): void {
    $user = User::factory()->create();
    $game = Game::create(['name' => 'Juego temporal para favoritos']);
    Sanctum::actingAs($user);

    $response = $this->postJson(route('favorites.store', $game));

    $response->assertCreated()
        ->assertJsonPath('id', $game->id)
        ->assertJsonPath('name', $game->name)
        ->assertJsonPath('genres', [])
        ->assertJsonPath('reviews_count', 0);

    $this->assertDatabaseHas('favorites', [
        'user_id' => $user->id,
        'game_id' => $game->id,
    ]);
});

test('returns 409 when the same game is already in the user favorites', function (): void {
    $user = User::factory()->create();
    $game = Game::create(['name' => 'Juego temporal para favorito duplicado']);
    $user->favorites()->create(['game_id' => $game->id]);
    Sanctum::actingAs($user);

    $response = $this->postJson(route('favorites.store', $game));

    $response->assertConflict()
        ->assertExactJson([
            'message' => 'This game is already in your favorites.',
        ]);

    expect($user->favorites()->where('game_id', $game->id)->count())->toBe(1);
});

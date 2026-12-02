<?php

use App\Models\Game;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Laravel\Sanctum\Sanctum;

pest()->use(DatabaseTransactions::class);

test('creates a review belonging to the authenticated user with 201', function (): void {
    $user = User::factory()->create();
    $game = Game::create(['name' => 'Juego temporal para reseñas']);
    $payload = ['score' => 8, 'comment' => 'Una aventura entretenida.'];
    Sanctum::actingAs($user);

    $response = $this->postJson(route('games.reviews.store', $game), $payload);

    $response->assertCreated()
        ->assertJsonStructure(['id', 'created_at', 'updated_at'])
        ->assertJsonPath('game_id', $game->id)
        ->assertJsonPath('user_id', $user->id)
        ->assertJsonPath('score', $payload['score'])
        ->assertJsonPath('comment', $payload['comment'])
        ->assertJsonPath('user.id', $user->id)
        ->assertJsonPath('user.name', $user->name);

    $this->assertDatabaseHas('reviews', [
        'id' => $response->json('id'),
        'game_id' => $game->id,
        'user_id' => $user->id,
        'score' => $payload['score'],
        'comment' => $payload['comment'],
    ]);
});

test('returns 403 when another user tries to modify a review regardless of role', function (string $role, string $method): void {
    $owner = User::factory()->create();
    $otherUser = User::factory()->create(['role' => $role]);
    $game = Game::create(['name' => 'Juego temporal para autorización']);
    $review = $game->reviews()->create([
        'user_id' => $owner->id,
        'score' => 8,
        'comment' => 'Reseña original.',
    ]);
    $originalAttributes = $review->fresh()->getAttributes();
    Sanctum::actingAs($otherUser);

    $response = $this->json($method, route('reviews.update', $review), [
        'score' => 2,
        'comment' => 'Intento de modificación ajena.',
    ]);

    $response->assertForbidden()
        ->assertJsonPath('message', 'This action is unauthorized.');

    $this->assertDatabaseHas('reviews', $originalAttributes);
})->with([
    'user' => [User::ROLE_USER],
    'moderator' => [User::ROLE_MODERATOR],
    'admin' => [User::ROLE_ADMIN],
])->with([
    'PUT' => ['PUT'],
    'PATCH' => ['PATCH'],
]);

test('allows the owner to update their review with 200 regardless of role', function (string $role, string $method): void {
    $owner = User::factory()->create(['role' => $role]);
    $game = Game::create(['name' => 'Juego temporal para editar reseñas']);
    $review = $game->reviews()->create([
        'user_id' => $owner->id,
        'score' => 8,
        'comment' => 'Reseña original.',
    ]);
    $payload = ['score' => 9, 'comment' => 'Mi opinión actualizada.'];
    Sanctum::actingAs($owner);

    $response = $this->json($method, route('reviews.update', $review), $payload);

    $response->assertOk()
        ->assertJsonPath('id', $review->id)
        ->assertJsonPath('game_id', $game->id)
        ->assertJsonPath('user_id', $owner->id)
        ->assertJsonPath('score', $payload['score'])
        ->assertJsonPath('comment', $payload['comment']);

    $this->assertDatabaseHas('reviews', [
        'id' => $review->id,
        'game_id' => $game->id,
        'user_id' => $owner->id,
        'score' => $payload['score'],
        'comment' => $payload['comment'],
    ]);
})->with([
    'user' => [User::ROLE_USER],
    'moderator' => [User::ROLE_MODERATOR],
    'admin' => [User::ROLE_ADMIN],
])->with([
    'PUT' => ['PUT'],
    'PATCH' => ['PATCH'],
]);

test('allows the owner to delete their review with 204 regardless of role', function (string $role): void {
    $owner = User::factory()->create(['role' => $role]);
    $game = Game::create(['name' => 'Juego temporal para eliminar reseñas propias']);
    $review = $game->reviews()->create([
        'user_id' => $owner->id,
        'score' => 8,
        'comment' => 'Reseña original.',
    ]);
    Sanctum::actingAs($owner);

    $response = $this->deleteJson(route('reviews.destroy', $review));

    $response->assertNoContent();
    $this->assertModelMissing($review);
    $this->assertModelExists($owner);
    $this->assertModelExists($game);
})->with([
    'user' => [User::ROLE_USER],
    'moderator' => [User::ROLE_MODERATOR],
    'admin' => [User::ROLE_ADMIN],
]);

test('returns 403 without modifying the review when a normal user tries to delete another user review', function (): void {
    $owner = User::factory()->create();
    $otherUser = User::factory()->create();
    $game = Game::create(['name' => 'Juego temporal con reseña protegida']);
    $review = $game->reviews()->create([
        'user_id' => $owner->id,
        'score' => 8,
        'comment' => 'Reseña original.',
    ]);
    $originalAttributes = $review->fresh()->getAttributes();
    Sanctum::actingAs($otherUser);

    $response = $this->deleteJson(route('reviews.destroy', $review));

    $response->assertForbidden()
        ->assertJsonPath('message', 'This action is unauthorized.');

    $this->assertDatabaseHas('reviews', $originalAttributes);
});

test('allows administrators and moderators to delete another user review with 204', function (string $role): void {
    $owner = User::factory()->create();
    $moderatingUser = User::factory()->create(['role' => $role]);
    $game = Game::create(['name' => 'Juego temporal para moderación de reseñas']);
    $review = $game->reviews()->create([
        'user_id' => $owner->id,
        'score' => 8,
        'comment' => 'Reseña para retirar.',
    ]);
    Sanctum::actingAs($moderatingUser);

    $response = $this->deleteJson(route('reviews.destroy', $review));

    $response->assertNoContent();
    $this->assertModelMissing($review);
    $this->assertModelExists($owner);
    $this->assertModelExists($game);
})->with([
    'moderator' => [User::ROLE_MODERATOR],
    'admin' => [User::ROLE_ADMIN],
]);

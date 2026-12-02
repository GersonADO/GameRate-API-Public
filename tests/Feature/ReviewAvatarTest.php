<?php

use App\Models\Game;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;

pest()->use(DatabaseTransactions::class);

test('returns only the public author fields including the current avatar in the paginated review list', function (bool $hasAvatar): void {
    $disk = Storage::fake('public');
    $user = User::factory()->create(['bio' => 'Private biography.']);
    $user->avatar = $hasAvatar ? 'avatars/'.$user->id.'/current.png' : null;
    $user->save();
    $game = Game::create(['name' => 'Juego para reseñas públicas']);
    $review = $user->reviews()->create(['game_id' => $game->id, 'score' => 9, 'comment' => 'Muy bueno.']);

    $this->getJson(route('games.reviews.index', $game))->assertOk()
        ->assertJsonPath('data.0.id', $review->id)
        ->assertJsonPath('data.0.user', [
            'id' => $user->id,
            'name' => $user->name,
            'avatar_url' => $hasAvatar ? $disk->url($user->avatar) : null,
        ])
        ->assertJsonStructure(['data', 'links', 'meta'])
        ->assertExactJsonStructure(['data' => ['*' => [
            'id', 'game_id', 'user_id', 'score', 'comment',
            'user' => ['id', 'name', 'avatar_url'],
            'created_at', 'updated_at',
        ]], 'links', 'meta']);
})->with(['without photo' => [false], 'with photo' => [true]]);

test('includes the avatar URL or null when creating a review while preserving the 201 contract', function (bool $hasAvatar): void {
    $disk = Storage::fake('public');
    $user = User::factory()->create();
    $user->avatar = $hasAvatar ? 'avatars/'.$user->id.'/current.webp' : null;
    $user->save();
    $game = Game::create(['name' => 'Juego para crear reseña']);
    Sanctum::actingAs($user);

    $response = $this->postJson(route('games.reviews.store', $game), ['score' => 8, 'comment' => 'Entretenido.']);

    $response->assertCreated()
        ->assertJsonPath('user', ['id' => $user->id, 'name' => $user->name, 'avatar_url' => $hasAvatar ? $disk->url($user->avatar) : null])
        ->assertExactJsonStructure(['id', 'game_id', 'user_id', 'score', 'comment', 'user' => ['id', 'name', 'avatar_url'], 'created_at', 'updated_at']);
    $this->assertDatabaseHas('reviews', ['id' => $response->json('id'), 'user_id' => $user->id, 'game_id' => $game->id, 'score' => 8]);
})->with(['without photo' => [false], 'with photo' => [true]]);

test('includes the current public avatar when the owner edits a review with PUT or PATCH', function (string $method): void {
    $disk = Storage::fake('public');
    $user = User::factory()->create();
    $user->avatar = 'avatars/'.$user->id.'/current.jpg';
    $user->save();
    $game = Game::create(['name' => 'Juego para editar reseña']);
    $review = $user->reviews()->create(['game_id' => $game->id, 'score' => 7]);
    Sanctum::actingAs($user);

    $this->json($method, route('reviews.update', $review), ['score' => 10, 'comment' => 'Opinión actualizada.'])
        ->assertOk()
        ->assertJsonPath('id', $review->id)
        ->assertJsonPath('user', ['id' => $user->id, 'name' => $user->name, 'avatar_url' => $disk->url($user->avatar)]);

    $this->assertDatabaseHas('reviews', ['id' => $review->id, 'score' => 10, 'comment' => 'Opinión actualizada.']);
})->with(['PUT', 'PATCH']);

test('reflects replacement removal and a name change in existing reviews without modifying the review record', function (): void {
    $disk = Storage::fake('public');
    $user = User::factory()->create();
    $oldPath = 'avatars/'.$user->id.'/old.png';
    $disk->put($oldPath, 'old photo');
    $user->avatar = $oldPath;
    $user->save();
    $game = Game::create(['name' => 'Juego con una reseña anterior']);
    $review = $user->reviews()->create(['game_id' => $game->id, 'score' => 8]);
    $originalReview = $review->fresh()->getAttributes();
    Sanctum::actingAs($user);

    $upload = $this->postJson(route('profile.avatar.store'), ['avatar' => UploadedFile::fake()->image('new.png')])->assertOk();
    $newUrl = $upload->json('user.avatar_url');
    expect($newUrl)->not->toBe($disk->url($oldPath));
    $this->patchJson(route('profile.update'), ['name' => 'Nombre público actualizado'])->assertOk();

    $this->getJson(route('games.reviews.index', $game))->assertOk()
        ->assertJsonPath('data.0.user', ['id' => $user->id, 'name' => 'Nombre público actualizado', 'avatar_url' => $newUrl]);

    Sanctum::actingAs($user->fresh());
    $this->getJson(route('profile.show'))->assertOk()
        ->assertJsonPath('recent_reviews.0.user.avatar_url', $newUrl)
        ->assertJsonPath('recent_reviews.0.game.id', $game->id);

    $this->deleteJson(route('profile.avatar.destroy'))->assertOk()->assertJsonPath('user.avatar_url', null);
    $this->getJson(route('games.reviews.index', $game))->assertOk()
        ->assertJsonPath('data.0.user.avatar_url', null);

    expect($review->fresh()->getAttributes())->toBe($originalReview);
});

test('eager loads avatars for a full public review page without one user query per review', function (): void {
    $game = Game::create(['name' => 'Juego con muchas reseñas']);

    foreach (range(1, 15) as $index) {
        $user = User::factory()->create();
        $user->avatar = 'avatars/'.$user->id.'/photo.png';
        $user->save();
        $user->reviews()->create(['game_id' => $game->id, 'score' => 8]);
    }

    DB::enableQueryLog();

    try {
        DB::flushQueryLog();
        $response = $this->getJson(route('games.reviews.index', $game))->assertOk()->assertJsonCount(15, 'data');

        expect(count(DB::getQueryLog()))->toBeLessThanOrEqual(4);

        foreach ($response->json('data') as $review) {
            expect($review['user']['avatar_url'])->not->toBeNull();
        }
    } finally {
        DB::disableQueryLog();
    }
});

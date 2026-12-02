<?php

use App\Models\Game;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;

pest()->use(DatabaseTransactions::class);

test('returns the approved personal review contract matching recent activity without private author fields', function (bool $hasImages): void {
    $disk = Storage::fake('public');
    $user = User::factory()->create(['bio' => 'Biografía privada.', 'role' => User::ROLE_MODERATOR]);
    $user->avatar = $hasImages ? 'avatars/'.$user->id.'/current.webp' : null;
    $user->save();
    $game = Game::create([
        'name' => 'Juego de reseña personal',
        'cover_image' => $hasImages ? 'games/personal/cover.png' : null,
    ]);
    $review = $user->reviews()->create([
        'game_id' => $game->id,
        'score' => 9,
        'comment' => $hasImages ? 'Excelente juego.' : null,
    ]);
    $review->forceFill(['created_at' => '2026-11-20 10:00:00', 'updated_at' => '2026-11-21 11:30:00'])->save();
    $token = $user->createToken('personal-reviews')->plainTextToken;
    $headers = ['Authorization' => 'Bearer '.$token];

    $response = $this->getJson(route('profile.reviews.index'), $headers);

    $response->assertOk()
        ->assertJsonPath('data', [[
            'id' => $review->id,
            'game_id' => $game->id,
            'user_id' => $user->id,
            'score' => 9,
            'comment' => $hasImages ? 'Excelente juego.' : null,
            'user' => [
                'id' => $user->id,
                'name' => $user->name,
                'avatar_url' => $hasImages ? $disk->url($user->avatar) : null,
            ],
            'created_at' => '2026-11-20 10:00:00',
            'updated_at' => '2026-11-21 11:30:00',
            'game' => [
                'id' => $game->id,
                'name' => 'Juego de reseña personal',
                'cover_image' => $hasImages ? $disk->url($game->cover_image) : null,
            ],
        ]])
        ->assertExactJsonStructure([
            'data' => ['*' => [
                'id', 'game_id', 'user_id', 'score', 'comment',
                'user' => ['id', 'name', 'avatar_url'],
                'game' => ['id', 'name', 'cover_image'],
                'created_at', 'updated_at',
            ]],
            'links', 'meta',
        ]);

    $profile = $this->getJson(route('profile.show'), $headers)->assertOk();
    expect($response->json('data'))->toBe($profile->json('recent_reviews'));
})->with(['null images and comment' => [false], 'public image URLs and comment' => [true]]);

test('returns an empty first page with Laravel metadata when only another account has reviews', function (): void {
    $user = User::factory()->create();
    $otherUser = User::factory()->create();
    $game = Game::create(['name' => 'Juego reseñado por otra cuenta']);
    $otherUser->reviews()->create(['game_id' => $game->id, 'score' => 10]);
    Sanctum::actingAs($user);

    $this->getJson(route('profile.reviews.index'))->assertOk()
        ->assertJsonPath('data', [])
        ->assertJsonPath('meta.total', 0)
        ->assertJsonPath('meta.current_page', 1)
        ->assertJsonPath('meta.last_page', 1)
        ->assertJsonPath('meta.per_page', 15)
        ->assertJsonPath('meta.from', null)
        ->assertJsonPath('meta.to', null)
        ->assertJsonPath('links.first', route('profile.reviews.index', ['page' => 1]))
        ->assertJsonPath('links.last', route('profile.reviews.index', ['page' => 1]))
        ->assertJsonPath('links.prev', null)
        ->assertJsonPath('links.next', null);
});

test('paginates only the owners reviews in descending creation order with an id tie break and keeps recent activity at five', function (): void {
    $user = User::factory()->create();
    $otherUser = User::factory()->create();
    $reviews = [];

    foreach (range(0, 16) as $index) {
        $game = Game::create(['name' => 'Juego paginado '.$index]);
        $review = $user->reviews()->create(['game_id' => $game->id, 'score' => 8]);
        $date = match ($index) {
            0 => '2026-11-21 10:00:00',
            1, 2 => '2026-11-20 10:00:00',
            default => '2026-11-19 10:00:00',
        };
        $review->forceFill(['created_at' => $date])->save();
        $reviews[] = $review;
        $otherUser->reviews()->create(['game_id' => $game->id, 'score' => 1]);
    }

    $expectedIds = [
        $reviews[0]->id, $reviews[2]->id, $reviews[1]->id,
        $reviews[16]->id, $reviews[15]->id, $reviews[14]->id, $reviews[13]->id,
        $reviews[12]->id, $reviews[11]->id, $reviews[10]->id, $reviews[9]->id,
        $reviews[8]->id, $reviews[7]->id, $reviews[6]->id, $reviews[5]->id,
        $reviews[4]->id, $reviews[3]->id,
    ];
    Sanctum::actingAs($user);

    $first = $this->getJson(route('profile.reviews.index'))->assertOk()
        ->assertJsonCount(15, 'data')
        ->assertJsonPath('meta.current_page', 1)
        ->assertJsonPath('meta.per_page', 15)
        ->assertJsonPath('meta.total', 17)
        ->assertJsonPath('meta.last_page', 2)
        ->assertJsonPath('meta.from', 1)
        ->assertJsonPath('meta.to', 15)
        ->assertJsonPath('meta.path', route('profile.reviews.index'))
        ->assertJsonPath('links.first', route('profile.reviews.index', ['page' => 1]))
        ->assertJsonPath('links.last', route('profile.reviews.index', ['page' => 2]))
        ->assertJsonPath('links.prev', null)
        ->assertJsonPath('links.next', route('profile.reviews.index', ['page' => 2]));

    $second = $this->getJson(route('profile.reviews.index', ['page' => 2]))->assertOk()
        ->assertJsonCount(2, 'data')
        ->assertJsonPath('meta.current_page', 2)
        ->assertJsonPath('meta.per_page', 15)
        ->assertJsonPath('meta.total', 17)
        ->assertJsonPath('meta.last_page', 2)
        ->assertJsonPath('meta.from', 16)
        ->assertJsonPath('meta.to', 17)
        ->assertJsonPath('links.prev', route('profile.reviews.index', ['page' => 1]))
        ->assertJsonPath('links.next', null);

    $items = [...$first->json('data'), ...$second->json('data')];
    expect(array_column($items, 'id'))->toBe($expectedIds);

    foreach ($items as $item) {
        expect($item['user_id'])->toBe($user->id);
        expect($item['user']['id'])->toBe($user->id);
        expect($item['game']['id'])->toBe($item['game_id']);
    }

    $profile = $this->getJson(route('profile.show'))->assertOk()
        ->assertJsonCount(5, 'recent_reviews')
        ->assertJsonPath('stats.reviews_count', 17)
        ->assertJsonPath('stats.average_score', 8);
    expect($profile->json('recent_reviews'))->toBe(array_slice($first->json('data'), 0, 5));

    $this->getJson(route('profile.reviews.index', ['page' => 3]))->assertOk()
        ->assertJsonPath('data', [])
        ->assertJsonPath('meta.total', 17)
        ->assertJsonPath('meta.current_page', 3)
        ->assertJsonPath('meta.last_page', 2)
        ->assertJsonPath('meta.per_page', 15)
        ->assertJsonPath('meta.from', null)
        ->assertJsonPath('meta.to', null)
        ->assertJsonPath('links.prev', route('profile.reviews.index', ['page' => 2]))
        ->assertJsonPath('links.next', null);
});

test('returns JSON 422 for invalid page values', function (mixed $page, string $message): void {
    $user = User::factory()->create();
    Sanctum::actingAs($user);

    $this->getJson(route('profile.reviews.index', ['page' => $page]))->assertUnprocessable()
        ->assertInvalid(['page' => $message]);
})->with([
    'zero' => [0, 'The page field must be at least 1.'],
    'negative' => [-1, 'The page field must be at least 1.'],
    'fraction' => ['1.5', 'The page field must be an integer.'],
    'text' => ['invalid', 'The page field must be an integer.'],
    'empty' => ['', 'The page field is required.'],
    'spaces' => ['   ', 'The page field is required.'],
    'array' => [[1], 'The page field must be an integer.'],
]);

test('rejects account selectors page size filters and custom ordering instead of accepting client controlled scope', function (string $field): void {
    $user = User::factory()->create();
    $otherUser = User::factory()->create();
    $game = Game::create(['name' => 'Actividad ajena protegida']);
    $review = $otherUser->reviews()->create(['game_id' => $game->id, 'score' => 9]);
    $originalAttributes = $review->fresh()->getAttributes();
    Sanctum::actingAs($user);

    $this->getJson(route('profile.reviews.index', ['page' => 1, $field => $otherUser->id]))
        ->assertUnprocessable()->assertJsonValidationErrors([$field === 'user.id' ? 'user_id' : $field]);

    expect($review->fresh()->getAttributes())->toBe($originalAttributes);
})->with(['user_id', 'id', 'account_id', 'user.id', 'per_page', 'limit', 'sort', 'search']);

test('rejects an empty account selector as well as selectors in a GET body', function (): void {
    $user = User::factory()->create();
    $otherUser = User::factory()->create();
    Sanctum::actingAs($user);

    $this->getJson(route('profile.reviews.index').'?user_id=')->assertUnprocessable()
        ->assertJsonValidationErrors(['user_id']);
    $this->json('GET', route('profile.reviews.index'), ['id' => $otherUser->id])->assertUnprocessable()
        ->assertJsonValidationErrors(['id']);
});

test('reflects editing and deleting through existing review endpoints in the listing and profile statistics', function (): void {
    $user = User::factory()->create();
    $firstGame = Game::create(['name' => 'Juego para editar']);
    $secondGame = Game::create(['name' => 'Juego que permanece']);
    $firstReview = $user->reviews()->create(['game_id' => $firstGame->id, 'score' => 6]);
    $firstReview->forceFill(['created_at' => '2026-11-21 10:00:00'])->save();
    $secondReview = $user->reviews()->create(['game_id' => $secondGame->id, 'score' => 10]);
    $secondReview->forceFill(['created_at' => '2026-11-20 10:00:00'])->save();
    Sanctum::actingAs($user);

    $this->patchJson(route('reviews.update', $firstReview), ['score' => 8, 'comment' => 'Comentario actualizado.'])->assertOk();
    $this->assertDatabaseHas('reviews', ['id' => $firstReview->id, 'score' => 8, 'comment' => 'Comentario actualizado.']);
    $this->getJson(route('profile.reviews.index'))->assertOk()
        ->assertJsonPath('data.0.id', $firstReview->id)
        ->assertJsonPath('data.0.score', 8)
        ->assertJsonPath('data.0.comment', 'Comentario actualizado.')
        ->assertJsonPath('meta.total', 2);
    $this->getJson(route('profile.show'))->assertOk()
        ->assertJsonPath('stats.reviews_count', 2)
        ->assertJsonPath('stats.average_score', 9)
        ->assertJsonPath('recent_reviews.0.score', 8);

    $this->deleteJson(route('reviews.destroy', $firstReview))->assertNoContent();
    $this->assertModelMissing($firstReview);
    $this->getJson(route('profile.reviews.index'))->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.id', $secondReview->id)
        ->assertJsonPath('meta.total', 1);
    $this->getJson(route('profile.show'))->assertOk()
        ->assertJsonPath('stats.reviews_count', 1)
        ->assertJsonPath('stats.average_score', 10);

    $this->deleteJson(route('reviews.destroy', $secondReview))->assertNoContent();
    $this->getJson(route('profile.reviews.index'))->assertOk()->assertJsonPath('data', [])->assertJsonPath('meta.total', 0);
    $this->getJson(route('profile.show'))->assertOk()
        ->assertJsonPath('stats.reviews_count', 0)
        ->assertJsonPath('stats.average_score', null)
        ->assertJsonPath('recent_reviews', []);
});

test('reads the current avatar after upload replacement and removal without rewriting earlier reviews', function (): void {
    $disk = Storage::fake('public');
    $user = User::factory()->create();
    $game = Game::create(['name' => 'Reseña anterior al avatar']);
    $review = $user->reviews()->create(['game_id' => $game->id, 'score' => 9]);
    $originalAttributes = $review->fresh()->getAttributes();
    Sanctum::actingAs($user);
    $urls = [];

    foreach (range(1, 2) as $attempt) {
        $upload = $this->postJson(route('profile.avatar.store'), ['avatar' => UploadedFile::fake()->image('photo.png')])->assertOk();
        $urls[] = $url = $upload->json('user.avatar_url');
        $disk->assertExists($user->fresh()->avatar);
        $this->getJson(route('profile.reviews.index'))->assertOk()
            ->assertJsonPath('data.0.user.avatar_url', $url);
    }

    expect($urls[0])->not->toBe($urls[1]);
    $this->deleteJson(route('profile.avatar.destroy'))->assertOk();
    $this->getJson(route('profile.reviews.index'))->assertOk()
        ->assertJsonPath('data.0.user.avatar_url', null);
    $this->getJson(route('profile.show'))->assertOk()
        ->assertJsonPath('recent_reviews.0.user.avatar_url', null)
        ->assertJsonPath('stats.reviews_count', 1)
        ->assertJsonPath('stats.average_score', 9);

    expect($review->fresh()->getAttributes())->toBe($originalAttributes);
});

test('eager loads authors and games for a full personal review page with a bounded query count', function (): void {
    $user = User::factory()->create();

    foreach (range(1, 15) as $index) {
        $game = Game::create(['name' => 'Juego de consultas '.$index]);
        $user->reviews()->create(['game_id' => $game->id, 'score' => 8]);
    }

    Sanctum::actingAs($user);
    DB::enableQueryLog();

    try {
        DB::flushQueryLog();
        $this->getJson(route('profile.reviews.index'))->assertOk()->assertJsonCount(15, 'data');

        expect(count(DB::getQueryLog()))->toBeLessThanOrEqual(4);
    } finally {
        DB::disableQueryLog();
    }
});

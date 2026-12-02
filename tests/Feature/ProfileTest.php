<?php

use App\Models\Game;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;

pest()->use(DatabaseTransactions::class);

test('returns the complete private profile with zero statistics and empty activity for a new account', function (): void {
    $user = User::factory()->unverified()->create([
        'name' => 'Ana',
        'email' => 'ana-profile@gamerate.example',
        'created_at' => '2026-11-01 10:30:00',
    ]);
    $token = $user->createToken('profile-test')->plainTextToken;

    $response = $this->getJson(route('profile.show'), ['Authorization' => 'Bearer '.$token]);

    $response->assertOk()->assertExactJson([
        'user' => [
            'id' => $user->id,
            'name' => 'Ana',
            'email' => 'ana-profile@gamerate.example',
            'email_verified_at' => null,
            'role' => 'user',
            'created_at' => '2026-11-01 10:30:00',
            'bio' => null,
            'avatar_url' => null,
        ],
        'stats' => ['favorites_count' => 0, 'reviews_count' => 0, 'average_score' => null],
        'recent_favorites' => [],
        'recent_reviews' => [],
    ]);
});

test('counts all personal activity and returns only the five most recent items ordered by date then id', function (): void {
    $user = User::factory()->create(['name' => 'Ana', 'bio' => 'Juegos independientes.']);
    $user->avatar = 'avatars/'.$user->id.'/stored.webp';
    $user->save();
    $otherUser = User::factory()->create();
    $favorites = [];
    $reviews = [];
    $dates = [
        '2026-11-20 10:00:00',
        '2026-11-20 10:00:00',
        '2026-11-18 10:00:00',
        '2026-11-19 10:00:00',
        '2026-11-17 10:00:00',
        '2026-11-16 10:00:00',
    ];

    foreach ($dates as $index => $date) {
        $game = Game::create([
            'name' => 'Juego personal '.$index,
            'cover_image' => $index === 1 ? 'games/personal/cover.jpg' : null,
        ]);
        $game->forceFill(['created_at' => '2026-01-01 00:00:00'])->save();
        $favorites[] = $favorite = $user->favorites()->create(['game_id' => $game->id]);
        $favorite->forceFill(['created_at' => $date])->save();
        $reviews[] = $user->reviews()->create([
            'game_id' => $game->id,
            'score' => $index === 5 ? 8 : 9,
            'comment' => $index === 1 ? 'Excelente.' : null,
        ]);
        $reviews[$index]->forceFill(['created_at' => $date, 'updated_at' => $date])->save();
        $otherUser->favorites()->create(['game_id' => $game->id, 'created_at' => '2026-11-21 12:00:00']);
        $otherUser->reviews()->create(['game_id' => $game->id, 'score' => 1]);
    }

    Sanctum::actingAs($user);

    $response = $this->getJson(route('profile.show', ['user_id' => $otherUser->id]));

    $response->assertOk()
        ->assertJsonPath('stats', ['favorites_count' => 6, 'reviews_count' => 6, 'average_score' => 8.83])
        ->assertJsonCount(5, 'recent_favorites')
        ->assertJsonCount(5, 'recent_reviews')
        ->assertJsonPath('user.avatar_url', Storage::disk('public')->url($user->avatar))
        ->assertJsonPath('recent_favorites.0.created_at', '2026-11-20 10:00:00')
        ->assertJsonPath('recent_favorites.0.game.name', 'Juego personal 1')
        ->assertJsonPath('recent_favorites.0.game.cover_image', Storage::disk('public')->url('games/personal/cover.jpg'))
        ->assertJsonPath('recent_favorites.1.game.cover_image', null)
        ->assertJsonPath('recent_reviews.0.user', [
            'id' => $user->id,
            'name' => 'Ana',
            'avatar_url' => Storage::disk('public')->url($user->avatar),
        ])
        ->assertJsonPath('recent_reviews.0.score', 9)
        ->assertJsonPath('recent_reviews.0.comment', 'Excelente.')
        ->assertJsonPath('recent_reviews.0.updated_at', '2026-11-20 10:00:00')
        ->assertExactJsonStructure([
            'user' => ['id', 'name', 'email', 'email_verified_at', 'role', 'created_at', 'bio', 'avatar_url'],
            'stats' => ['favorites_count', 'reviews_count', 'average_score'],
            'recent_favorites' => ['*' => ['id', 'game_id', 'game' => ['id', 'name', 'cover_image'], 'created_at']],
            'recent_reviews' => ['*' => [
                'id', 'game_id', 'user_id', 'score', 'comment',
                'user' => ['id', 'name', 'avatar_url'],
                'game' => ['id', 'name', 'cover_image'],
                'created_at', 'updated_at',
            ]],
        ]);

    $expectedOrder = [1, 0, 3, 2, 4];
    expect(array_column($response->json('recent_favorites'), 'id'))
        ->toBe(array_map(fn (int $index): int => $favorites[$index]->id, $expectedOrder));
    expect(array_column($response->json('recent_reviews'), 'id'))
        ->toBe(array_map(fn (int $index): int => $reviews[$index]->id, $expectedOrder));

    foreach ($response->json('recent_reviews') as $review) {
        expect($review['user_id'])->toBe($user->id);
        expect($review['game']['id'])->toBe($review['game_id']);
    }
});

test('keeps the personal average null when only another user has reviewed a favorite game', function (): void {
    $user = User::factory()->create();
    $otherUser = User::factory()->create();
    $game = Game::create(['name' => 'Favorito sin reseña propia']);
    $user->favorites()->create(['game_id' => $game->id]);
    $otherUser->reviews()->create(['game_id' => $game->id, 'score' => 10]);
    Sanctum::actingAs($user);

    $this->getJson(route('profile.show'))->assertOk()
        ->assertJsonPath('stats', ['favorites_count' => 1, 'reviews_count' => 0, 'average_score' => null])
        ->assertJsonPath('recent_reviews', []);
});

test('returns a null public avatar in personal activity while preserving the public review contract', function (): void {
    $user = User::factory()->create();
    $game = Game::create(['name' => 'Reseña sin fotografía']);
    $review = $user->reviews()->create(['game_id' => $game->id, 'score' => 8]);
    Sanctum::actingAs($user);

    $this->getJson(route('profile.show'))->assertOk()
        ->assertJsonPath('recent_reviews.0.user.avatar_url', null)
        ->assertJsonPath('recent_reviews.0.comment', null);

    $this->getJson(route('games.reviews.index', $game))->assertOk()
        ->assertJsonPath('data.0.id', $review->id)
        ->assertJsonPath('data.0.user', ['id' => $user->id, 'name' => $user->name, 'avatar_url' => null])
        ->assertJsonMissingPath('data.0.game')
        ->assertJsonPath('data.0.user.avatar_url', null);
});

test('loads the populated profile with a bounded number of queries instead of one query per activity item', function (): void {
    $user = User::factory()->create();

    foreach (range(1, 6) as $index) {
        $game = Game::create(['name' => 'Juego para consultas '.$index]);
        $user->favorites()->create(['game_id' => $game->id]);
        $user->reviews()->create(['game_id' => $game->id, 'score' => 8]);
    }

    Sanctum::actingAs($user);
    DB::enableQueryLog();

    try {
        DB::flushQueryLog();
        $this->getJson(route('profile.show'))->assertOk();

        expect(count(DB::getQueryLog()))->toBeLessThanOrEqual(7);
    } finally {
        DB::disableQueryLog();
    }
});

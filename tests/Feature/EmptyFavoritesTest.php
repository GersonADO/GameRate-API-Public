<?php

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Laravel\Sanctum\Sanctum;

pest()->use(DatabaseTransactions::class);

test('returns an empty favorites list for a new authenticated user', function (): void {
    $user = User::factory()->create();
    Sanctum::actingAs($user);

    $response = $this->getJson(route('favorites.index'));

    $response->assertOk()
        ->assertJsonPath('data', [])
        ->assertJsonPath('meta.total', 0);
});

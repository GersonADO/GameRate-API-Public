<?php

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;

pest()->use(DatabaseTransactions::class);

test('updates only the supplied editable fields and returns the complete updated profile with 200', function (array $payload, string $expectedName, ?string $expectedBio): void {
    $this->freezeTime();
    $user = User::factory()->unverified()->create(['name' => 'Nombre original', 'bio' => 'Biografía original']);
    $otherUser = User::factory()->create();
    $otherAttributes = $otherUser->fresh()->getAttributes();
    $expectedAttributes = $user->fresh()->getAttributes();
    $expectedAttributes['name'] = $expectedName;
    $expectedAttributes['bio'] = $expectedBio;
    Sanctum::actingAs($user);

    $response = $this->patchJson(route('profile.update'), $payload);

    $response->assertOk()->assertExactJson([
        'user' => [
            'id' => $user->id,
            'name' => $expectedName,
            'email' => $user->email,
            'email_verified_at' => null,
            'role' => $user->role,
            'created_at' => $user->created_at->toDateTimeString(),
            'bio' => $expectedBio,
            'avatar_url' => null,
        ],
    ]);

    expect($user->fresh()->getAttributes())->toBe($expectedAttributes);
    expect($otherUser->fresh()->getAttributes())->toBe($otherAttributes);
})->with([
    'name only' => [['name' => 'Ana María'], 'Ana María', 'Biografía original'],
    'bio only' => [['bio' => 'Nueva biografía'], 'Nombre original', 'Nueva biografía'],
    'both fields' => [['name' => 'Ana', 'bio' => 'Nueva biografía'], 'Ana', 'Nueva biografía'],
    'remove bio with null' => [['bio' => null], 'Nombre original', null],
    'empty bio becomes null' => [['bio' => ''], 'Nombre original', null],
    'whitespace bio becomes null' => [['bio' => "  \t\n "], 'Nombre original', null],
    'trim name' => [['name' => '  Ana  '], 'Ana', 'Biografía original'],
    'maximum Unicode lengths' => [['name' => str_repeat('á', 255), 'bio' => str_repeat('ñ', 250)], str_repeat('á', 255), str_repeat('ñ', 250)],
]);

test('returns 422 without changing the account for invalid editable fields', function (array $payload, string $field, string $message): void {
    $user = User::factory()->create(['bio' => 'Biografía original']);
    $originalAttributes = $user->fresh()->getAttributes();
    Sanctum::actingAs($user);

    $this->patchJson(route('profile.update'), $payload)->assertUnprocessable()
        ->assertInvalid([$field => $message]);

    expect($user->fresh()->getAttributes())->toBe($originalAttributes);
})->with([
    'empty name' => [['name' => ''], 'name', 'The name field is required.'],
    'spaces only name' => [['name' => '   '], 'name', 'The name field is required.'],
    'null name' => [['name' => null], 'name', 'The name field is required.'],
    'nonstring name' => [['name' => ['Ana']], 'name', 'The name field must be a string.'],
    'long name' => [['name' => str_repeat('a', 256)], 'name', 'The name field must not be greater than 255 characters.'],
    'long bio' => [['bio' => str_repeat('ñ', 251)], 'bio', 'The bio field must not be greater than 250 characters.'],
    'nonstring bio' => [['bio' => ['texto']], 'bio', 'The bio field must be a string.'],
    'no fields' => [[], 'name', 'At least one of name or bio must be provided.'],
    'no editable fields' => [['unexpected' => 'value'], 'name', 'At least one of name or bio must be provided.'],
]);

test('returns 422 when a sensitive field is present even if it is null', function (string $field, mixed $value): void {
    $user = User::factory()->create();
    $originalAttributes = $user->fresh()->getAttributes();
    Sanctum::actingAs($user);

    $this->patchJson(route('profile.update'), ['name' => 'No guardar', $field => $value])
        ->assertUnprocessable()
        ->assertJsonValidationErrors([$field]);

    expect($user->fresh()->getAttributes())->toBe($originalAttributes);
})->with([
    'user_id' => ['user_id'],
    'id' => ['id'],
    'role' => ['role'],
    'email' => ['email'],
    'password' => ['password'],
    'avatar' => ['avatar'],
    'avatar_url' => ['avatar_url'],
])->with([
    'value' => ['forbidden-value'],
    'null' => [null],
]);

test('cannot target another account using a user identifier in the body or query string', function (): void {
    $user = User::factory()->create();
    $otherUser = User::factory()->create();
    $originalAttributes = $otherUser->fresh()->getAttributes();
    Sanctum::actingAs($user);

    $this->patchJson(route('profile.update', ['user_id' => $otherUser->id]), ['name' => 'Intento ajeno'])
        ->assertUnprocessable()->assertJsonValidationErrors(['user_id']);

    $this->patchJson(route('profile.update'), ['name' => 'Intento ajeno', 'id' => $otherUser->id])
        ->assertUnprocessable()->assertJsonValidationErrors(['id']);

    expect($otherUser->fresh()->getAttributes())->toBe($originalAttributes);
});

test('returns the stored avatar URL after editing text without changing the photograph reference', function (): void {
    $user = User::factory()->create();
    $user->avatar = 'avatars/'.$user->id.'/existing.png';
    $user->save();
    Sanctum::actingAs($user);

    $this->patchJson(route('profile.update'), ['bio' => 'Texto actualizado'])
        ->assertOk()->assertJsonPath('user.avatar_url', Storage::disk('public')->url($user->avatar));

    $this->assertDatabaseHas('users', ['id' => $user->id, 'avatar' => $user->avatar, 'bio' => 'Texto actualizado']);
});

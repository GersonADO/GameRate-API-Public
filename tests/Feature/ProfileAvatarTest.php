<?php

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;

pest()->use(DatabaseTransactions::class);

test('uploads a valid image to the authenticated account and preserves every other personal field', function (string $extension): void {
    $this->freezeTime();
    $disk = Storage::fake('public');
    $user = User::factory()->unverified()->create(['bio' => 'Mi biografía', 'role' => User::ROLE_MODERATOR]);
    $originalAttributes = $user->fresh()->getAttributes();
    $token = $user->createToken('avatar-test')->plainTextToken;
    $file = UploadedFile::fake()->image('profile.'.$extension, 32, 24);

    $response = $this->postJson(route('profile.avatar.store'), ['avatar' => $file], ['Authorization' => 'Bearer '.$token]);

    $path = $user->fresh()->avatar;
    expect($path)->toStartWith('avatars/'.$user->id.'/')->not->toContain('://');
    expect(basename($path))->not->toBe('profile.'.$extension);
    $disk->assertExists($path);
    $disk->assertCount('avatars/'.$user->id, 1);
    $response->assertOk()->assertExactJson([
        'user' => [
            'id' => $user->id,
            'name' => $user->name,
            'email' => $user->email,
            'email_verified_at' => null,
            'role' => User::ROLE_MODERATOR,
            'created_at' => $user->created_at->toDateTimeString(),
            'bio' => 'Mi biografía',
            'avatar_url' => $disk->url($path),
        ],
    ]);
    $originalAttributes['avatar'] = $path;
    expect($user->fresh()->getAttributes())->toBe($originalAttributes);

    $this->app['auth']->forgetGuards();
    $this->getJson(route('profile.show'), ['Authorization' => 'Bearer '.$token])->assertOk()
        ->assertJsonPath('user.avatar_url', $disk->url($path));
})->with(['jpg', 'jpeg', 'png', 'webp']);

test('accepts an image at the 2048 KiB limit', function (): void {
    $disk = Storage::fake('public');
    $user = User::factory()->create();
    Sanctum::actingAs($user);

    $this->postJson(route('profile.avatar.store'), [
        'avatar' => UploadedFile::fake()->image('limit.png')->size(2048),
    ])->assertOk();

    $disk->assertExists($user->fresh()->avatar);
});

test('returns 422 for missing invalid oversized unsupported or damaged image content without changing the previous avatar', function (string $case): void {
    $disk = Storage::fake('public');
    $user = User::factory()->create();
    $oldPath = 'avatars/'.$user->id.'/old.png';
    $disk->put($oldPath, 'previous photo');
    $user->avatar = $oldPath;
    $user->save();
    $originalAttributes = $user->fresh()->getAttributes();
    Sanctum::actingAs($user);

    $file = match ($case) {
        'missing' => null,
        'oversized' => UploadedFile::fake()->image('large.png')->size(2049),
        'renamed text' => UploadedFile::fake()->createWithContent('fake.jpg', 'This is not an image.'),
        'GIF' => UploadedFile::fake()->image('unsupported.gif'),
        'SVG' => UploadedFile::fake()->createWithContent('unsupported.svg', '<svg xmlns="http://www.w3.org/2000/svg" width="10" height="10"></svg>'),
        'damaged PNG' => UploadedFile::fake()->createWithContent('broken.png', substr(UploadedFile::fake()->image('valid.png')->get(), 0, 33)),
        'path string' => 'avatars/another-user/photo.jpg',
    };

    $response = $this->postJson(route('profile.avatar.store'), $file === null ? [] : ['avatar' => $file]);

    $response->assertUnprocessable()->assertJsonValidationErrors(['avatar']);

    if ($case === 'damaged PNG') {
        $response->assertInvalid(['avatar' => 'The avatar must be a valid, decodable image.']);
    }

    expect($user->fresh()->getAttributes())->toBe($originalAttributes);
    $disk->assertExists($oldPath);
    $disk->assertCount('avatars/'.$user->id, 1);
})->with(['missing', 'oversized', 'renamed text', 'GIF', 'SVG', 'damaged PNG', 'path string']);

test('uses real file content rather than the declared MIME type or filename', function (): void {
    $disk = Storage::fake('public');
    $user = User::factory()->create();
    Sanctum::actingAs($user);
    $fake = UploadedFile::fake()->createWithContent('not-image.tmp', '%PDF-1.7 this is not a photograph');
    $file = new UploadedFile($fake->getPathname(), 'photo.png', 'image/png', UPLOAD_ERR_OK, true);

    $this->postJson(route('profile.avatar.store'), ['avatar' => $file])
        ->assertUnprocessable()->assertJsonValidationErrors(['avatar']);

    expect($user->fresh()->avatar)->toBeNull();
    $disk->assertEmpty();
});

test('rejects extra sensitive or client storage fields for avatar operations without changing either account', function (string $method, string $field): void {
    $disk = Storage::fake('public');
    $user = User::factory()->create();
    $otherUser = User::factory()->create();
    $originalAttributes = $user->fresh()->getAttributes();
    $otherAttributes = $otherUser->fresh()->getAttributes();
    Sanctum::actingAs($user);
    $payload = [$field => $otherUser->id];

    if ($method === 'POST') {
        $payload['avatar'] = UploadedFile::fake()->image('valid.png');
    }

    $this->json($method, route($method === 'POST' ? 'profile.avatar.store' : 'profile.avatar.destroy'), $payload)
        ->assertUnprocessable()->assertJsonValidationErrors([$field]);

    expect($user->fresh()->getAttributes())->toBe($originalAttributes);
    expect($otherUser->fresh()->getAttributes())->toBe($otherAttributes);
    $disk->assertEmpty();
})->with(['POST', 'DELETE'])->with([
    'user_id', 'id', 'role', 'email', 'password', 'name', 'bio', 'avatar_url', 'path', 'avatar_path', 'user.id',
]);

test('rejects null sensitive fields and identifiers in the query string', function (string $method): void {
    $disk = Storage::fake('public');
    $user = User::factory()->create();
    $otherUser = User::factory()->create();
    Sanctum::actingAs($user);
    $payload = ['role' => null];

    if ($method === 'POST') {
        $payload['avatar'] = UploadedFile::fake()->image('valid.png');
    }

    $route = $method === 'POST' ? 'profile.avatar.store' : 'profile.avatar.destroy';
    $this->json($method, route($route, ['user_id' => $otherUser->id]), $payload)
        ->assertUnprocessable()->assertJsonValidationErrors(['user_id', 'role']);

    expect($user->fresh()->avatar)->toBeNull();
    expect($otherUser->fresh()->avatar)->toBeNull();
    $disk->assertEmpty();
})->with(['POST', 'DELETE']);

test('replaces the photograph with a unique URL and removes only the previously associated file', function (): void {
    $disk = Storage::fake('public');
    $user = User::factory()->create();
    $oldPath = 'avatars/'.$user->id.'/old.png';
    $unrelatedPath = 'avatars/'.$user->id.'/unrelated.png';
    $disk->put($oldPath, 'old');
    $disk->put($unrelatedPath, 'unrelated');
    $user->avatar = $oldPath;
    $user->save();
    Sanctum::actingAs($user);

    $response = $this->postJson(route('profile.avatar.store'), ['avatar' => UploadedFile::fake()->image('new.png')]);

    $newPath = $user->fresh()->avatar;
    expect($newPath)->not->toBe($oldPath);
    $response->assertOk()->assertJsonPath('user.avatar_url', $disk->url($newPath));
    $disk->assertExists($newPath);
    $disk->assertExists($unrelatedPath);
    $disk->assertMissing($oldPath);
});

test('waits for the containing transaction to commit before deleting the previous photo', function (string $method): void {
    $disk = Storage::fake('public');
    $user = User::factory()->create();
    $oldPath = 'avatars/'.$user->id.'/old.png';
    $disk->put($oldPath, 'old');
    $user->avatar = $oldPath;
    $user->save();
    Sanctum::actingAs($user);
    DB::beginTransaction();

    try {
        $route = $method === 'POST' ? 'profile.avatar.store' : 'profile.avatar.destroy';
        $payload = $method === 'POST' ? ['avatar' => UploadedFile::fake()->image('new.png')] : [];
        $this->json($method, route($route), $payload)->assertOk();
        $disk->assertExists($oldPath);
    } finally {
        DB::commit();
    }

    $disk->assertMissing($oldPath);
})->with(['POST', 'DELETE']);

test('preserves the old photo when writing returns false or throws and removes any partial new file', function (bool $throws): void {
    $disk = Storage::fake('public');
    $user = User::factory()->create();
    $oldPath = 'avatars/'.$user->id.'/old.png';
    $disk->put($oldPath, 'old');
    $user->avatar = $oldPath;
    $user->save();
    Sanctum::actingAs($user);
    $mock = Mockery::mock($disk);
    $mock->shouldReceive('putFileAs')->once()->andReturnUsing(function (string $directory, UploadedFile $file, string $name) use ($disk, $throws): false {
        $disk->put($directory.'/'.$name, 'partial write');

        if ($throws) {
            throw new RuntimeException('Simulated storage failure.');
        }

        return false;
    });
    Storage::set('public', $mock);

    $this->postJson(route('profile.avatar.store'), ['avatar' => UploadedFile::fake()->image('new.png')])
        ->assertStatus(503)->assertExactJson(['message' => 'Unable to save profile photo. Please try again.']);

    expect($user->fresh()->avatar)->toBe($oldPath);
    $disk->assertExists($oldPath);
    $disk->assertCount('avatars/'.$user->id, 1);
})->with(['false return' => [false], 'exception' => [true]]);

test('preserves the old reference and file when persistence fails and cleans up the new upload', function (string $method, bool $throws): void {
    $disk = Storage::fake('public');
    $user = User::factory()->create();
    $oldPath = 'avatars/'.$user->id.'/old.png';
    $disk->put($oldPath, 'old');
    $user->avatar = $oldPath;
    $user->save();
    Sanctum::actingAs($user);
    $dispatcher = User::getEventDispatcher();
    User::setEventDispatcher(clone $dispatcher);
    User::saving(function (User $savingUser) use ($user, $throws): bool {
        if ($savingUser->is($user) && $savingUser->isDirty('avatar')) {
            if ($throws) {
                throw new RuntimeException('Simulated persistence failure.');
            }

            return false;
        }

        return true;
    });

    try {
        $route = $method === 'POST' ? 'profile.avatar.store' : 'profile.avatar.destroy';
        $payload = $method === 'POST' ? ['avatar' => UploadedFile::fake()->image('new.png')] : [];
        $this->json($method, route($route), $payload)->assertStatus(500);
    } finally {
        User::setEventDispatcher($dispatcher);
    }

    expect($user->fresh()->avatar)->toBe($oldPath);
    $disk->assertExists($oldPath);
    $disk->assertCount('avatars/'.$user->id, 1);
})->with(['POST', 'DELETE'])->with(['cancelled save' => [false], 'exception' => [true]]);

test('keeps a successful change and logs failures limited to cleaning up the previous file', function (string $method, bool $throws): void {
    $disk = Storage::fake('public');
    $user = User::factory()->create();
    $oldPath = 'avatars/'.$user->id.'/old.png';
    $disk->put($oldPath, 'old');
    $user->avatar = $oldPath;
    $user->save();
    Sanctum::actingAs($user);
    Log::spy();
    $mock = Mockery::mock($disk);

    if ($throws) {
        $mock->shouldReceive('delete')->with($oldPath)->once()->andThrow(new RuntimeException('Cleanup failure.'));
    } else {
        $mock->shouldReceive('delete')->with($oldPath)->once()->andReturn(false);
    }

    Storage::set('public', $mock);
    $route = $method === 'POST' ? 'profile.avatar.store' : 'profile.avatar.destroy';
    $payload = $method === 'POST' ? ['avatar' => UploadedFile::fake()->image('new.png')] : [];
    $response = $this->json($method, route($route), $payload)->assertOk();
    $newPath = $user->fresh()->avatar;

    if ($method === 'POST') {
        expect($newPath)->not->toBe($oldPath)->not->toBeNull();
        $disk->assertExists($newPath);
        $response->assertJsonPath('user.avatar_url', $disk->url($newPath));
    } else {
        expect($newPath)->toBeNull();
        $response->assertJsonPath('user.avatar_url', null);
    }

    $disk->assertExists($oldPath);
    Log::shouldHaveReceived('warning')->once()->with('Unable to clean up profile photo.', Mockery::on(
        fn (array $context): bool => $context['user_id'] === $user->id && $context['path'] === $oldPath
    ));
})->with(['POST', 'DELETE'])->with(['false return' => [false], 'exception' => [true]]);

test('deletes the photo idempotently while preserving all other user data and other accounts files', function (): void {
    $this->freezeTime();
    $disk = Storage::fake('public');
    $user = User::factory()->create(['bio' => 'Biografía conservada']);
    $otherUser = User::factory()->create();
    $oldPath = 'avatars/'.$user->id.'/old.png';
    $otherPath = 'avatars/'.$otherUser->id.'/other.png';
    $disk->put($oldPath, 'old');
    $disk->put($otherPath, 'other');
    $user->avatar = $oldPath;
    $user->save();
    $expectedAttributes = $user->fresh()->getAttributes();
    $expectedAttributes['avatar'] = null;
    Sanctum::actingAs($user);

    foreach (range(1, 2) as $attempt) {
        $this->deleteJson(route('profile.avatar.destroy'))->assertOk()
            ->assertJsonPath('user.avatar_url', null)
            ->assertExactJsonStructure(['user' => ['id', 'name', 'email', 'email_verified_at', 'role', 'created_at', 'bio', 'avatar_url']]);
    }

    expect($user->fresh()->getAttributes())->toBe($expectedAttributes);
    $disk->assertMissing($oldPath);
    $disk->assertExists($otherPath);
});

test('never deletes another user photo game cover or traversal target even if the stored reference is invalid', function (string $method, string $case): void {
    $disk = Storage::fake('public');
    $user = User::factory()->create();
    $otherUser = User::factory()->create();
    $otherPath = 'avatars/'.$otherUser->id.'/other.png';
    $coverPath = 'games/1/cover.png';
    $disk->put($otherPath, 'other');
    $disk->put($coverPath, 'cover');
    $user->avatar = match ($case) {
        'other account' => $otherPath,
        'game cover' => $coverPath,
        'traversal' => 'avatars/'.$user->id.'/../../games/1/cover.png',
    };
    $user->save();
    Sanctum::actingAs($user);
    $route = $method === 'POST' ? 'profile.avatar.store' : 'profile.avatar.destroy';
    $payload = $method === 'POST' ? ['avatar' => UploadedFile::fake()->image('new.png')] : [];

    $this->json($method, route($route), $payload)->assertOk();

    $disk->assertExists($otherPath);
    $disk->assertExists($coverPath);
})->with(['POST', 'DELETE'])->with(['other account', 'game cover', 'traversal']);

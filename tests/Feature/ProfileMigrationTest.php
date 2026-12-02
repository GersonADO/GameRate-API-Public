<?php

use App\Models\User;
use Illuminate\Support\Facades\Schema;

test('adds nullable profile columns on the isolated database without changing existing user data', function (): void {
    $user = User::factory()->create();
    $originalAttributes = $user->fresh()->getAttributes();

    try {
        $this->artisan('migrate', [
            '--path' => 'database/migrations/2026_11_21_183755_add_avatar_and_bio_to_users_table.php',
            '--no-interaction' => true,
        ])->assertSuccessful();

        $columns = collect(Schema::getColumns('users'))->keyBy('name');

        expect($columns['avatar']['type'])->toBe('varchar(255)');
        expect($columns['avatar']['nullable'])->toBeTrue();
        expect($columns['bio']['type'])->toBe('varchar(250)');
        expect($columns['bio']['nullable'])->toBeTrue();

        $migratedAttributes = $user->fresh()->getAttributes();

        expect($migratedAttributes['avatar'])->toBeNull();
        expect($migratedAttributes['bio'])->toBeNull();
        expect(array_intersect_key($migratedAttributes, $originalAttributes))->toBe($originalAttributes);
    } finally {
        $user->delete();
    }
});

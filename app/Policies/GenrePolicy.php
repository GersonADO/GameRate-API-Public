<?php

namespace App\Policies;

use App\Models\Genre;
use App\Models\User;

class GenrePolicy
{
    public function create(User $user): bool
    {
        return $user->isAdmin() || $user->isModerator();
    }

    public function update(User $user, Genre $genre): bool
    {
        return $user->isAdmin() || $user->isModerator();
    }

    public function delete(User $user, Genre $genre): bool
    {
        return $user->isAdmin();
    }
}

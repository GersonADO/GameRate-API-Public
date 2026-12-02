<?php

namespace App\Policies;

use App\Models\User;

class UserPolicy
{
    public function changeRole(User $actor, User $user): bool
    {
        return $actor->isAdmin() && ! $user->isAdmin();
    }
}

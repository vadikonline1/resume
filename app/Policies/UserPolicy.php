<?php

namespace App\Policies;

use App\Models\User;

class UserPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->isAdmin();
    }

    /**
     * Schimbarea rolului: doar administratorul, și nu pentru propriul cont
     * (ca să nu-și poată pierde singur accesul).
     */
    public function changeRole(User $user, User $target): bool
    {
        return $user->isAdmin() && $user->isNot($target);
    }

    public function suspend(User $user, User $target): bool
    {
        return $user->isAdmin() && $user->isNot($target);
    }
}

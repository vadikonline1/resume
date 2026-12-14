<?php

namespace App\Policies;

use App\Models\Resume;
use App\Models\User;

/**
 * Doar proprietarul își vede și își editează CV-urile. Adminul le poate vedea (moderare), nu edita.
 */
class ResumePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->isPerson();
    }

    public function view(User $user, Resume $resume): bool
    {
        return $resume->isOwnedBy($user) || $user->isAdmin();
    }

    public function create(User $user): bool
    {
        return $user->isPerson()
            && $user->resumes()->count() < (int) config('resumes.max_per_user');
    }

    public function update(User $user, Resume $resume): bool
    {
        return $resume->isOwnedBy($user);
    }

    public function delete(User $user, Resume $resume): bool
    {
        return $resume->isOwnedBy($user);
    }
}

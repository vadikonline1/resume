<?php

namespace App\Policies;

use App\Models\ResumeImport;
use App\Models\User;

/**
 * Importurile sunt private: doar candidatul care le-a încărcat le vede, le aplică sau le șterge.
 */
class ResumeImportPolicy
{
    public function create(User $user): bool
    {
        return $user->isPerson();
    }

    public function view(User $user, ResumeImport $import): bool
    {
        return $import->isOwnedBy($user);
    }

    public function update(User $user, ResumeImport $import): bool
    {
        return $import->isOwnedBy($user);
    }

    public function delete(User $user, ResumeImport $import): bool
    {
        return $import->isOwnedBy($user);
    }
}

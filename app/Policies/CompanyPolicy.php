<?php

namespace App\Policies;

use App\Models\Company;
use App\Models\User;

class CompanyPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->isAdmin();
    }

    public function view(User $user, Company $company): bool
    {
        return $user->isAdmin() || $user->belongsToCompany($company);
    }

    /**
     * Un cont de companie își creează profilul dacă nu face parte deja dintr-o companie.
     */
    public function create(User $user): bool
    {
        return $user->isCompany() && $user->company() === null;
    }

    public function update(User $user, Company $company): bool
    {
        return $user->isAdmin() || $user->ownsCompany($company);
    }

    public function manageMembers(User $user, Company $company): bool
    {
        return $user->isAdmin() || $user->ownsCompany($company);
    }

    /**
     * Tokenurile API ale companiei (creare, listare, revocare) sunt doar pentru proprietari.
     */
    public function manageApiTokens(User $user, Company $company): bool
    {
        return $user->ownsCompany($company);
    }

    public function verify(User $user, Company $company): bool
    {
        return $user->isAdmin();
    }

    public function delete(User $user, Company $company): bool
    {
        return $user->isAdmin();
    }
}

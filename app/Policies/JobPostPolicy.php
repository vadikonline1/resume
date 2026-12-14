<?php

namespace App\Policies;

use App\Enums\JobStatus;
use App\Models\JobPost;
use App\Models\User;

/**
 * Anunțurile companiilor (docs/PLAN.md §10).
 *
 * - Orice membru al companiei gestionează anunțurile (creare, editare, publicare, închidere).
 * - Ștergerea e doar pentru proprietarii companiei.
 * - Un anunț respins nu se poate republica de companie; îl restabilește moderatorul.
 * - Moderarea (respingere, restabilire) e doar pentru admin.
 */
class JobPostPolicy
{
    /** Lista „Anunțuri” din panoul companiei. */
    public function viewAny(User $user): bool
    {
        return $user->isAdmin() || ($user->isCompany() && $user->company() !== null);
    }

    public function view(User $user, JobPost $job): bool
    {
        return $user->isAdmin() || $user->belongsToCompany($job->company);
    }

    public function create(User $user): bool
    {
        return $user->isCompany() && $user->company() !== null;
    }

    public function update(User $user, JobPost $job): bool
    {
        return $user->belongsToCompany($job->company);
    }

    public function publish(User $user, JobPost $job): bool
    {
        return $job->status !== JobStatus::Rejected && $user->belongsToCompany($job->company);
    }

    public function close(User $user, JobPost $job): bool
    {
        return $job->status === JobStatus::Published && $user->belongsToCompany($job->company);
    }

    public function delete(User $user, JobPost $job): bool
    {
        return $user->ownsCompany($job->company);
    }

    public function moderate(User $user): bool
    {
        return $user->isAdmin();
    }
}

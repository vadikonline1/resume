<?php

namespace App\Policies;

use App\Models\JobApplication;
use App\Models\User;

/**
 * Candidatura: compania anunțului o gestionează cât e activă; candidatul și-o poate retrage.
 */
class JobApplicationPolicy
{
    public function manage(User $user, JobApplication $application): bool
    {
        return $user->isCompany() && ! $application->isWithdrawn() && $user->belongsToCompany($application->job->company);
    }

    /**
     * CV-ul trimis la candidatură, chiar dacă e privat pe web: candidatul l-a dat acestei companii.
     */
    public function viewResume(User $user, JobApplication $application): bool
    {
        return $this->manage($user, $application)
            && $application->resume !== null
            && $application->user !== null
            && ! $application->user->isSuspended();
    }

    public function withdraw(User $user, JobApplication $application): bool
    {
        return $application->user_id === $user->id && ! $application->isWithdrawn();
    }
}

<?php

namespace App\Actions\Companies;

use App\Enums\UserRole;
use App\Models\CompanyInvitation;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class AcceptCompanyInvitation
{
    /**
     * Adaugă utilizatorul în compania care l-a invitat și șterge invitația.
     * Un cont de persoană devine cont de companie; un administrator nu poate accepta.
     */
    public function handle(User $user, CompanyInvitation $invitation): void
    {
        if ($invitation->isExpired() || strcasecmp($invitation->email, $user->email) !== 0) {
            throw ValidationException::withMessages([
                'invitation' => __('This invitation is not valid for this email address or has expired.'),
            ]);
        }

        if ($user->isAdmin()) {
            throw ValidationException::withMessages([
                'invitation' => __('Administrator accounts cannot join a company.'),
            ]);
        }

        if ($user->companies()->exists()) {
            throw ValidationException::withMessages([
                'invitation' => __('You are already a member of a company.'),
            ]);
        }

        DB::transaction(function () use ($user, $invitation): void {
            $user->role = UserRole::Company;
            $user->save();

            $invitation->company->members()->attach($user, ['role' => $invitation->role->value]);
            $invitation->delete();
        });

        $user->unsetRelation('companies');
    }
}

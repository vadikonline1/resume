<?php

namespace App\Actions\Companies;

use App\Enums\CompanyRole;
use App\Models\Company;
use App\Models\CompanyInvitation;
use App\Models\User;
use App\Notifications\CompanyInvitationNotification;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class InviteCompanyMember
{
    /**
     * Creează (sau reînnoiește) invitația și trimite emailul cu link-ul de acceptare.
     */
    public function handle(Company $company, User $inviter, string $email, CompanyRole $role = CompanyRole::Member): CompanyInvitation
    {
        $email = Str::lower(trim($email));

        if ($company->members()->where('email', $email)->exists()) {
            throw ValidationException::withMessages([
                'email' => __('This person is already a member of the company.'),
            ]);
        }

        $existing = User::where('email', $email)->first();

        if ($existing && ($existing->isAdmin() || $existing->companies()->exists())) {
            throw ValidationException::withMessages([
                'email' => __('This account cannot be invited: it is an administrator or already belongs to a company.'),
            ]);
        }

        $invitation = $company->invitations()->firstOrNew(['email' => $email]);
        $invitation->role = $role;
        $invitation->invited_by = $inviter->id;
        $plainToken = $invitation->refreshToken();
        $invitation->save();

        Notification::route('mail', $email)->notify(
            new CompanyInvitationNotification($company, $inviter, $plainToken, $invitation->expires_at),
        );

        return $invitation;
    }
}

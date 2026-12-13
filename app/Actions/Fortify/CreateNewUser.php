<?php

namespace App\Actions\Fortify;

use App\Actions\Companies\AcceptCompanyInvitation;
use App\Concerns\PasswordValidationRules;
use App\Concerns\ProfileValidationRules;
use App\Enums\CompanyRole;
use App\Enums\UserRole;
use App\Models\Company;
use App\Models\CompanyInvitation;
use App\Models\User;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Laravel\Fortify\Contracts\CreatesNewUsers;

class CreateNewUser implements CreatesNewUsers
{
    use PasswordValidationRules, ProfileValidationRules;

    /**
     * Validate and create a newly registered user.
     *
     * Tipul contului: „person” (candidat) sau „company”. Pentru companie se creează
     * și profilul companiei, cu utilizatorul ca proprietar. Cu o invitație validă,
     * contul intră direct ca membru în compania care l-a invitat.
     *
     * @param  array<string, string>  $input
     */
    public function create(array $input): User
    {
        $invitation = filled($input['invitation'] ?? null)
            ? CompanyInvitation::findByPlainToken((string) $input['invitation'])
            : null;

        if ($invitation) {
            $input['account_type'] = UserRole::Company->value;
        }

        Validator::make($input, [
            ...$this->profileRules(),
            'password' => $this->passwordRules(),
            'account_type' => ['required', Rule::in(array_map(fn (UserRole $role) => $role->value, UserRole::registrable()))],
            'company_name' => [Rule::requiredIf(! $invitation && ($input['account_type'] ?? null) === UserRole::Company->value), 'nullable', 'string', 'max:255'],
        ], [], [
            'account_type' => __('account type'),
            'company_name' => __('company name'),
        ])->validate();

        if (filled($input['invitation'] ?? null) && (! $invitation || $invitation->isExpired() || strcasecmp($invitation->email, $input['email']) !== 0)) {
            throw ValidationException::withMessages([
                'email' => __('This invitation is not valid for this email address or has expired.'),
            ]);
        }

        return DB::transaction(function () use ($input, $invitation): User {
            $user = User::create([
                'name' => $input['name'],
                'email' => $input['email'],
                'password' => $input['password'],
                'locale' => App::getLocale(),
            ]);

            $user->role = UserRole::from($input['account_type']);
            $user->save();

            if ($invitation) {
                // Link-ul din emailul de invitație dovedește deja adresa de email.
                $user->forceFill(['email_verified_at' => now()])->save();
                app(AcceptCompanyInvitation::class)->handle($user, $invitation);
                session()->forget('url.intended');
            } elseif ($user->isCompany()) {
                $company = Company::create(['name' => $input['company_name']]);
                $company->members()->attach($user, ['role' => CompanyRole::Owner->value]);
            }

            return $user;
        });
    }
}

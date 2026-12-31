<?php

namespace App\Models;

use App\Enums\CompanyRole;
use App\Enums\TwoFactorMethod;
use App\Enums\UserRole;
use App\Services\TelegramBot;
use Carbon\CarbonImmutable;
use Database\Factories\UserFactory;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Laravel\Fortify\Contracts\PasskeyUser;
use Laravel\Fortify\PasskeyAuthenticatable;
use Laravel\Fortify\TwoFactorAuthenticatable;
use Laravel\Sanctum\HasApiTokens;

/**
 * @property int $id
 * @property string $name
 * @property string $email
 * @property UserRole $role
 * @property string|null $locale
 * @property CarbonImmutable|null $suspended_at
 * @property string|null $telegram_id
 * @property CarbonImmutable|null $two_factor_email_enabled_at
 * @property CarbonImmutable|null $two_factor_telegram_enabled_at
 * @property Carbon|null $email_verified_at
 * @property string $password
 * @property string|null $two_factor_secret
 * @property string|null $two_factor_recovery_codes
 * @property Carbon|null $two_factor_confirmed_at
 * @property string|null $remember_token
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property Carbon|null $deleted_at
 * @property-read Collection<int, Company> $companies
 */
#[Fillable(['name', 'email', 'password', 'locale', 'telegram_id'])]
#[Hidden(['password', 'two_factor_secret', 'two_factor_recovery_codes', 'remember_token'])]
class User extends Authenticatable implements MustVerifyEmail, PasskeyUser
{
    /** @use HasFactory<UserFactory> */
    use HasApiTokens, HasFactory, Notifiable, PasskeyAuthenticatable, SoftDeletes, TwoFactorAuthenticatable;

    /**
     * @var array<string, mixed>
     */
    protected $attributes = [
        'role' => 'person',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'role' => UserRole::class,
            'suspended_at' => 'datetime',
            'two_factor_email_enabled_at' => 'datetime',
            'two_factor_telegram_enabled_at' => 'datetime',
        ];
    }

    public function isAdmin(): bool
    {
        return $this->role === UserRole::Admin;
    }

    public function isCompany(): bool
    {
        return $this->role === UserRole::Company;
    }

    public function isPerson(): bool
    {
        return $this->role === UserRole::Person;
    }

    public function isRecruiter(): bool
    {
        return $this->role === UserRole::Recruiter;
    }

    /**
     * Metodele de autentificare în doi pași active pentru cont.
     *
     * @return list<TwoFactorMethod>
     */
    public function twoFactorMethods(): array
    {
        $methods = [];

        if ($this->two_factor_secret && $this->two_factor_confirmed_at) {
            $methods[] = TwoFactorMethod::App;
        }

        if ($this->two_factor_email_enabled_at) {
            $methods[] = TwoFactorMethod::Email;
        }

        if ($this->two_factor_telegram_enabled_at && filled($this->telegram_id) && app(TelegramBot::class)->isConfigured()) {
            $methods[] = TwoFactorMethod::Telegram;
        }

        return $methods;
    }

    public function requiresTwoFactor(): bool
    {
        return $this->twoFactorMethods() !== [];
    }

    /**
     * Limba în care îi scriem utilizatorului (emailuri), sau limba implicită a platformei.
     */
    public function preferredLanguage(): string
    {
        return $this->locale ?: (string) config('app.default_locale');
    }

    public function isSuspended(): bool
    {
        return $this->suspended_at !== null;
    }

    /**
     * Companiile din care face parte utilizatorul (în practică cel mult una).
     *
     * @return BelongsToMany<Company, $this>
     */
    public function companies(): BelongsToMany
    {
        return $this->belongsToMany(Company::class)
            ->withPivot('role')
            ->withTimestamps();
    }

    /**
     * Compania curentă a utilizatorului (prima la care este membru).
     */
    public function company(): ?Company
    {
        return $this->companies->first();
    }

    public function companyRole(): ?CompanyRole
    {
        $company = $this->company();

        return $company
            ? CompanyRole::tryFrom((string) $company->getRelationValue('pivot')->getAttribute('role'))
            : null;
    }

    public function ownsCompany(Company $company): bool
    {
        return $this->companies->contains(
            fn (Company $c) => $c->is($company) && $c->getRelationValue('pivot')->getAttribute('role') === CompanyRole::Owner->value,
        );
    }

    public function belongsToCompany(Company $company): bool
    {
        return $this->companies->contains(fn (Company $c) => $c->is($company));
    }

    /**
     * Pagina publică a recrutorului (doar pentru rolul recrutor).
     *
     * @return HasOne<RecruiterProfile, $this>
     */
    public function recruiterProfile(): HasOne
    {
        return $this->hasOne(RecruiterProfile::class);
    }

    /**
     * CV-urile utilizatorului (candidat).
     *
     * @return HasMany<Resume, $this>
     */
    public function resumes(): HasMany
    {
        return $this->hasMany(Resume::class);
    }

    /**
     * Get the user's initials
     */
    public function initials(): string
    {
        $initials = Str::initials($this->name, true);

        return Str::length($initials) > 1
            ? Str::substr($initials, 0, 1).Str::substr($initials, -1)
            : $initials;
    }
}

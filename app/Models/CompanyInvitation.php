<?php

namespace App\Models;

use App\Enums\CompanyRole;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

/**
 * @property int $id
 * @property int $company_id
 * @property int|null $invited_by
 * @property string $email
 * @property CompanyRole $role
 * @property string $token
 * @property CarbonImmutable $expires_at
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property-read Company $company
 * @property-read User|null $inviter
 */
#[Fillable(['email', 'role', 'invited_by'])]
#[Hidden(['token'])]
class CompanyInvitation extends Model
{
    public const VALID_DAYS = 7;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'role' => CompanyRole::class,
            'expires_at' => 'datetime',
        ];
    }

    /**
     * Generează un token nou: în baza de date se păstrează doar hash-ul,
     * iar valoarea în clar se întoarce o singură dată (pentru link-ul din email).
     */
    public function refreshToken(): string
    {
        $plain = Str::random(48);

        $this->token = static::hashToken($plain);
        $this->expires_at = now()->addDays(self::VALID_DAYS);

        return $plain;
    }

    public static function hashToken(string $plain): string
    {
        return hash('sha256', $plain);
    }

    public static function findByPlainToken(string $plain): ?self
    {
        return static::where('token', static::hashToken($plain))->first();
    }

    public function isExpired(): bool
    {
        return $this->expires_at->isPast();
    }

    /**
     * @return BelongsTo<Company, $this>
     */
    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function inviter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'invited_by');
    }
}

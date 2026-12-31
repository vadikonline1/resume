<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * Conversația dintre o companie și un candidat (docs/PLAN.md §14A). Orice membru al companiei o vede.
 *
 * @property int $id
 * @property int $company_id
 * @property int $user_id candidatul
 * @property CarbonImmutable|null $blocked_at candidatul nu mai primește mesaje de la companie
 * @property CarbonImmutable|null $last_message_at
 * @property-read Company $company
 * @property-read User|null $candidate null dacă și-a dezactivat contul
 * @property-read ConversationMessage|null $latestMessage
 */
#[Fillable(['company_id', 'user_id', 'blocked_at', 'last_message_at'])]
class Conversation extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'blocked_at' => 'datetime',
            'last_message_at' => 'datetime',
        ];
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
    public function candidate(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    /**
     * @return HasMany<ConversationMessage, $this>
     */
    public function messages(): HasMany
    {
        return $this->hasMany(ConversationMessage::class)->orderBy('id');
    }

    /**
     * @return HasOne<ConversationMessage, $this>
     */
    public function latestMessage(): HasOne
    {
        return $this->hasOne(ConversationMessage::class)->latestOfMany();
    }

    public function isBlocked(): bool
    {
        return $this->blocked_at !== null;
    }

    /**
     * Conversațiile utilizatorului: ale companiei lui sau ale lui ca persoană.
     *
     * @param  Builder<Conversation>  $query
     * @return Builder<Conversation>
     */
    public function scopeForUser(Builder $query, User $user): Builder
    {
        return $user->isCompany()
            ? $query->where('company_id', $user->company()->id ?? 0)
            : $query->where('user_id', $user->id);
    }

    /**
     * Mesajele necitite din conversațiile utilizatorului (scrise de cealaltă parte).
     */
    public static function unreadCountFor(User $user): int
    {
        return ConversationMessage::query()
            ->whereNull('read_at')
            ->where('from_company', ! $user->isCompany())
            ->whereIn('conversation_id', static::query()->forUser($user)->select('id'))
            ->count();
    }
}

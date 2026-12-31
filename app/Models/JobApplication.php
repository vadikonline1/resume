<?php

namespace App\Models;

use App\Enums\ApplicationStatus;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Str;

/**
 * Candidatura unei persoane la un anunț publicat (cu CV-ul ales și un mesaj opțional).
 *
 * @property int $id
 * @property int $job_post_id
 * @property int $user_id
 * @property int|null $resume_id
 * @property string|null $message
 * @property string $tracking_token token în linkul CV-ului dat companiei (utm_content)
 * @property ApplicationStatus $status
 * @property CarbonImmutable|null $status_changed_at
 * @property CarbonImmutable|null $seen_at când a văzut-o compania prima dată (null = nouă)
 * @property CarbonImmutable $created_at
 * @property-read JobPost $job
 * @property-read Resume|null $resume
 * @property-read User|null $user null dacă și-a dezactivat contul
 */
#[Fillable(['job_post_id', 'user_id', 'resume_id', 'message', 'tracking_token', 'status', 'status_changed_at', 'seen_at'])]
class JobApplication extends Model
{
    protected static function booted(): void
    {
        static::creating(function (JobApplication $application) {
            $application->tracking_token ??= static::newToken();
        });

        static::created(function (JobApplication $application) {
            ApplicationEvent::query()->create([
                'user_id' => $application->user_id,
                'job_application_id' => $application->id,
                'type' => ApplicationEvent::TYPE_APPLIED,
                'occurred_at' => $application->created_at,
            ]);
        });
    }

    public static function newToken(): string
    {
        return Str::random(64);
    }

    /**
     * ID-ul candidaturii după token, doar dacă aparține CV-ului dat (altfel null).
     */
    public static function idForToken(Resume $resume, mixed $token): ?int
    {
        if (! is_string($token) || strlen($token) !== 64) {
            return null;
        }

        $id = static::query()
            ->where('resume_id', $resume->id)
            ->where('tracking_token', $token)
            ->value('id');

        return $id === null ? null : (int) $id;
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => ApplicationStatus::class,
            'status_changed_at' => 'datetime',
            'seen_at' => 'datetime',
        ];
    }

    public function isWithdrawn(): bool
    {
        return $this->status === ApplicationStatus::Withdrawn;
    }

    /**
     * Candidaturile pe care le vede compania: neretrase și cu contul candidatului activ.
     *
     * @param  Builder<JobApplication>  $query
     * @return Builder<JobApplication>
     */
    public function scopeActive(Builder $query): Builder
    {
        return $query->where($query->qualifyColumn('status'), '!=', ApplicationStatus::Withdrawn->value)->whereHas('user');
    }

    /**
     * Cronologia candidaturii, de la cea mai veche.
     *
     * @return HasMany<ApplicationEvent, $this>
     */
    public function events(): HasMany
    {
        return $this->hasMany(ApplicationEvent::class)->orderBy('occurred_at')->orderBy('id');
    }

    /**
     * @return BelongsTo<JobPost, $this>
     */
    public function job(): BelongsTo
    {
        return $this->belongsTo(JobPost::class, 'job_post_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return HasOne<JobApplicationEvaluation, $this>
     */
    public function evaluation(): HasOne
    {
        return $this->hasOne(JobApplicationEvaluation::class);
    }

    /**
     * @return BelongsTo<Resume, $this>
     */
    public function resume(): BelongsTo
    {
        return $this->belongsTo(Resume::class);
    }
}

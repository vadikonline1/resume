<?php

namespace App\Models;

use App\Enums\ApplicationStatus;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

/**
 * Un destinatar al unei trimiteri de CV pe email (docs/PLAN.md §8). Un rând per adresă.
 *
 * @property int $id
 * @property int $user_id
 * @property int $resume_id
 * @property string $recipient_email
 * @property string $recipient_domain
 * @property string $subject
 * @property string|null $message
 * @property string $locale
 * @property bool $attach_pdf
 * @property string $tracking_token
 * @property string $status queued|sent|failed|suppressed
 * @property string|null $error
 * @property ApplicationStatus|null $response răspunsul companiei din email (null = încă niciunul)
 * @property CarbonImmutable|null $responded_at
 * @property CarbonImmutable|null $sent_at
 * @property CarbonImmutable $created_at
 * @property-read Resume|null $resume
 * @property-read User $user
 */
class ResumeSend extends Model
{
    public const STATUS_QUEUED = 'queued';

    public const STATUS_SENT = 'sent';

    public const STATUS_FAILED = 'failed';

    public const STATUS_SUPPRESSED = 'suppressed';

    protected $guarded = ['id'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'attach_pdf' => 'boolean',
            'response' => ApplicationStatus::class,
            'responded_at' => 'datetime',
            'sent_at' => 'datetime',
            'created_at' => 'datetime',
        ];
    }

    public static function newToken(): string
    {
        return Str::random(64);
    }

    /**
     * ID-ul trimiterii după token, doar dacă aparține CV-ului dat (altfel null).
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
     * Valoarea utm_source din linkul din email. Modul din CV_UTM_SOURCE_MODE (docs/PLAN.md §8):
     * domain (implicit, ex. firma.md), token sau email (adresa completă, evită în producție).
     */
    public function utmSource(): string
    {
        return match (config('resumes.send.utm_source_mode')) {
            'email' => $this->recipient_email,
            'token' => $this->tracking_token,
            default => $this->recipient_domain,
        };
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return BelongsTo<Resume, $this>
     */
    public function resume(): BelongsTo
    {
        return $this->belongsTo(Resume::class);
    }

    /**
     * Deschiderile paginii CV-ului atribuite acestei trimiteri.
     *
     * @return HasMany<ResumeView, $this>
     */
    public function views(): HasMany
    {
        return $this->hasMany(ResumeView::class, 'send_id');
    }

    /**
     * Cronologia trimiterii (trimis, deschis, răspuns), de la cea mai veche.
     *
     * @return HasMany<ApplicationEvent, $this>
     */
    public function events(): HasMany
    {
        return $this->hasMany(ApplicationEvent::class)->orderBy('occurred_at')->orderBy('id');
    }
}

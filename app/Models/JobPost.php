<?php

namespace App\Models;

use App\Enums\EmploymentType;
use App\Enums\JobRemote;
use App\Enums\JobStatus;
use App\Enums\PostCategory;
use App\Observers\JobPostObserver;
use App\Support\TextSearch;
use Carbon\CarbonImmutable;
use Database\Factories\JobPostFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\ObservedBy;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Spatie\Translatable\HasTranslations;

/**
 * Anunț de angajare (docs/PLAN.md §3, §10).
 *
 * @property int $id
 * @property int $company_id
 * @property int|null $created_by
 * @property string $source
 * @property string|null $external_id
 * @property array<string, string> $title
 * @property array<string, string> $description
 * @property string|null $location
 * @property JobRemote $remote
 * @property EmploymentType|null $employment_type
 * @property PostCategory|null $category
 * @property int|null $salary_min
 * @property int|null $salary_max
 * @property string|null $currency
 * @property string|null $apply_url
 * @property string|null $apply_email
 * @property JobStatus $status
 * @property string|null $moderation_note
 * @property CarbonImmutable|null $published_at
 * @property CarbonImmutable|null $expires_at
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property CarbonImmutable|null $deleted_at
 * @property array<string, mixed>|null $ai_criteria criteriile companiei pentru evaluarea AI
 * @property-read Company $company
 * @property-read User|null $creator
 */
#[ObservedBy([JobPostObserver::class])]
#[Fillable(['company_id', 'created_by', 'source', 'external_id', 'title', 'description', 'location', 'remote', 'employment_type', 'category', 'salary_min', 'salary_max', 'currency', 'apply_url', 'apply_email', 'status', 'moderation_note', 'published_at', 'expires_at', 'ai_criteria'])]
class JobPost extends Model
{
    /** @use HasFactory<JobPostFactory> */
    use HasFactory, HasTranslations, SoftDeletes;

    /** @var list<string> */
    public array $translatable = ['title', 'description'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'remote' => JobRemote::class,
            'employment_type' => EmploymentType::class,
            'category' => PostCategory::class,
            'status' => JobStatus::class,
            'salary_min' => 'integer',
            'salary_max' => 'integer',
            'published_at' => 'datetime',
            'expires_at' => 'datetime',
            'ai_criteria' => 'array',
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
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * @return HasMany<JobApplication, $this>
     */
    public function applications(): HasMany
    {
        return $this->hasMany(JobApplication::class);
    }

    /**
     * Anunțurile vizibile public: publicate și nescadente.
     *
     * @param  Builder<JobPost>  $query
     * @return Builder<JobPost>
     */
    public function scopeListed(Builder $query): Builder
    {
        return $query->where('status', JobStatus::Published->value)
            ->where(fn (Builder $q) => $q->whereNull('expires_at')->orWhere('expires_at', '>', now()));
    }

    /**
     * Publicate, dar al căror termen a trecut (le închide comanda `jobs:expire`).
     *
     * @param  Builder<JobPost>  $query
     * @return Builder<JobPost>
     */
    public function scopeExpired(Builder $query): Builder
    {
        return $query->where('status', JobStatus::Published->value)
            ->whereNotNull('expires_at')
            ->where('expires_at', '<=', now());
    }

    /**
     * Filtrele din lista publică: cuvinte cheie (titlu, descriere, companie), locație, domeniu, mod de lucru, tip de angajare.
     *
     * @param  Builder<JobPost>  $query
     * @param  array{q?: string|null, category?: string|null, location?: string|null, remote?: string|null, employment_type?: string|null}  $filters
     * @return Builder<JobPost>
     */
    public function scopeFilter(Builder $query, array $filters): Builder
    {
        $keywords = $filters['q'] ?? null;
        $category = $filters['category'] ?? null;
        $location = $filters['location'] ?? null;
        $remote = $filters['remote'] ?? null;
        $employmentType = $filters['employment_type'] ?? null;

        return $query
            ->when(filled($keywords), fn (Builder $q) => $q->where(fn (Builder $q) => TextSearch::apply($q, ['title', 'description'], (string) $keywords)
                ->orWhereHas('company', fn (Builder $q) => TextSearch::apply($q, ['name'], (string) $keywords))))
            ->when(filled($category), fn (Builder $q) => $q->where('category', $category))
            ->when(filled($location), fn (Builder $q) => TextSearch::apply($q, ['location'], (string) $location))
            ->when(filled($remote), fn (Builder $q) => $q->where('remote', $remote))
            ->when(filled($employmentType), fn (Builder $q) => $q->where('employment_type', $employmentType));
    }

    public function isListed(): bool
    {
        return $this->status === JobStatus::Published
            && ($this->expires_at === null || $this->expires_at->isFuture());
    }

    /**
     * Publică (sau republică) anunțul pentru încă un ciclu de expirare.
     */
    public function publish(): void
    {
        $this->status = JobStatus::Published;
        $this->published_at = now();
        $this->expires_at = now()->addDays((int) config('jobs.expiry_days'));
        $this->moderation_note = null;
        $this->save();
    }

    public function close(): void
    {
        $this->status = JobStatus::Closed;
        $this->save();
    }

    public function reject(string $note): void
    {
        $this->status = JobStatus::Rejected;
        $this->moderation_note = $note;
        $this->save();
    }

    /**
     * Moderatorul restabilește un anunț respins ca ciornă; compania îl poate publica din nou.
     */
    public function restoreToDraft(): void
    {
        $this->status = JobStatus::Draft;
        $this->moderation_note = null;
        $this->save();
    }

    /**
     * Textul în limba cerută; dacă lipsește, cade pe limba implicită, apoi pe orice traducere existentă.
     */
    public function text(string $field, string $locale): string
    {
        $value = (string) $this->getTranslation($field, $locale, false);

        if ($value === '') {
            $value = (string) $this->getTranslation($field, (string) config('app.default_locale'), false);
        }

        if ($value === '') {
            $value = collect($this->getTranslations($field))->first(fn (string $text) => $text !== '') ?? '';
        }

        return $value;
    }

    public function salaryLabel(): ?string
    {
        if ($this->salary_min === null && $this->salary_max === null) {
            return null;
        }

        $amount = match (true) {
            $this->salary_min !== null && $this->salary_max !== null => number_format($this->salary_min, 0, '.', ' ').' – '.number_format($this->salary_max, 0, '.', ' '),
            $this->salary_min !== null => __('from :amount', ['amount' => number_format($this->salary_min, 0, '.', ' ')]),
            default => __('up to :amount', ['amount' => number_format((int) $this->salary_max, 0, '.', ' ')]),
        };

        return trim($amount.' '.$this->currency);
    }
}

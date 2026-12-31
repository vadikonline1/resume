<?php

namespace App\Models;

use App\Enums\Locale;
use App\Enums\PostCategory;
use App\Enums\ResumeSectionType;
use App\Observers\ResumeObserver;
use App\Resumes\ResumeTemplates;
use Carbon\CarbonImmutable;
use Database\Factories\ResumeFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\ObservedBy;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * @property int $id
 * @property int $user_id
 * @property string $title
 * @property string $slug
 * @property string $template_key
 * @property string|null $template_color
 * @property string $default_locale
 * @property list<string> $enabled_locales
 * @property string $translation_fallback
 * @property bool $is_published
 * @property bool $visible_to_companies persoana acceptă ca firmele verificate să găsească CV-ul
 * @property PostCategory|null $category
 * @property CarbonImmutable|null $published_at
 * @property array<string, mixed>|null $privacy
 * @property string|null $photo_path
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property CarbonImmutable|null $deleted_at
 * @property-read User $user
 * @property-read ResumePersonal|null $personal
 * @property-read Collection<int, ResumeSection> $sections
 * @property-read Collection<int, ResumeView> $views
 */
#[ObservedBy([ResumeObserver::class])]
#[Fillable(['title', 'slug', 'template_key', 'template_color', 'default_locale', 'enabled_locales', 'translation_fallback', 'privacy', 'category', 'visible_to_companies'])]
class Resume extends Model
{
    /** @use HasFactory<ResumeFactory> */
    use HasFactory, SoftDeletes;

    public const SLUG_PATTERN = '/^[a-z0-9]+(?:-[a-z0-9]+)*$/';

    /** Modurile de vizibilitate din docs/PLAN.md §6. */
    public const MODES = ['public', 'link_only', 'private'];

    /** Comutatoarele de confidențialitate (true = vizibil pentru vizitatori). */
    public const PRIVACY_FLAGS = ['show_email', 'show_phone', 'show_address', 'show_birth_date', 'show_photo', 'show_last_name', 'hide_in_search'];

    /** Ce se afișează pentru un câmp netradus (docs/PLAN.md §7): textul din limba principală sau nimic. */
    public const TRANSLATION_FALLBACKS = ['default', 'hide'];

    /** @var array<string, mixed> */
    protected $attributes = ['translation_fallback' => 'default', 'visible_to_companies' => false];

    protected static function booted(): void
    {
        static::creating(function (Resume $resume): void {
            $resume->default_locale = $resume->default_locale ?: Locale::default()->value;
            $resume->enabled_locales = $resume->enabled_locales ?: [$resume->default_locale];
            $resume->privacy = array_merge(static::defaultPrivacy(), $resume->privacy ?? []);
            $resume->template_key = $resume->template_key ?: ResumeTemplates::default();

            if (blank($resume->slug)) {
                $resume->slug = static::uniqueSlug($resume->user->name ?? $resume->title);
            }
        });

        // is_published urmează modul: „public” și „link_only” sunt publicate, „private” nu.
        static::saving(function (Resume $resume): void {
            $resume->is_published = $resume->mode() !== 'private';

            if ($resume->is_published && $resume->published_at === null) {
                $resume->published_at = now();
            }
        });

        static::forceDeleted(function (Resume $resume): void {
            if ($resume->photo_path) {
                Storage::disk('local')->delete($resume->photo_path);
            }
        });
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'enabled_locales' => 'array',
            'privacy' => 'array',
            'category' => PostCategory::class,
            'is_published' => 'boolean',
            'visible_to_companies' => 'boolean',
            'published_at' => 'datetime',
        ];
    }

    /**
     * Setările implicite de confidențialitate (docs/PLAN.md §6): totul ascuns, CV-ul privat.
     *
     * @return array<string, mixed>
     */
    public static function defaultPrivacy(): array
    {
        return [
            'mode' => 'private',
            'show_email' => false,
            'show_phone' => false,
            'show_address' => false,
            'show_birth_date' => false,
            'show_photo' => true,
            'show_last_name' => true,
            'hide_in_search' => true,
        ];
    }

    /**
     * Setările de confidențialitate complete (valorile lipsă iau valorile implicite).
     *
     * @return array<string, mixed>
     */
    public function privacySettings(): array
    {
        $privacy = array_merge(static::defaultPrivacy(), $this->privacy ?? []);

        if (! in_array($privacy['mode'], self::MODES, true)) {
            $privacy['mode'] = 'private';
        }

        return $privacy;
    }

    public function mode(): string
    {
        return (string) $this->privacySettings()['mode'];
    }

    public function shows(string $flag): bool
    {
        return (bool) ($this->privacySettings()[$flag] ?? false);
    }

    /**
     * Pagina se poate indexa doar în modul „public” și dacă persoana nu a cerut ascunderea din căutare.
     */
    public function isIndexable(): bool
    {
        return $this->mode() === 'public' && ! $this->shows('hide_in_search');
    }

    /**
     * Vizitatorii pot deschide CV-ul (modurile „public” și „link_only”, contul activ).
     */
    public function isVisibleToVisitors(): bool
    {
        return $this->mode() !== 'private' && ! $this->user->isSuspended();
    }

    /**
     * CV-urile din căutarea companiilor: cu acordul persoanei, publicate și cu contul activ (docs/PLAN.md §14A).
     *
     * @param  Builder<Resume>  $query
     * @return Builder<Resume>
     */
    public function scopeFindableByCompanies(Builder $query): Builder
    {
        return $query->where('visible_to_companies', true)
            ->where('is_published', true)
            ->whereHas('user', fn (Builder $user) => $user->whereNull('suspended_at'));
    }

    /**
     * Confidențialitatea CV-ului trimis la o candidatură: compania vede datele de contact și numele întreg
     * (formularul spune asta înainte de trimitere); adresa și data nașterii rămân după setările persoanei.
     *
     * @return array<string, mixed>
     */
    public function applicationPrivacy(): array
    {
        return array_merge($this->privacySettings(), ['show_email' => true, 'show_phone' => true, 'show_last_name' => true, 'show_photo' => true]);
    }

    /**
     * Limba în care se afișează CV-ul public: cea cerută dacă e activată, altfel limba principală.
     */
    public function publicLocale(?string $locale): string
    {
        return in_array($locale, $this->enabled_locales, true) ? (string) $locale : $this->default_locale;
    }

    /**
     * Câmpurile netraduse se ascund în celelalte limbi (în loc să afișeze textul din limba principală).
     */
    public function hidesUntranslated(): bool
    {
        return $this->translation_fallback === 'hide';
    }

    /**
     * Limbile activate, cu limba principală prima.
     *
     * @return list<string>
     */
    public function locales(): array
    {
        return array_values(array_unique([$this->default_locale, ...$this->enabled_locales]));
    }

    /**
     * Slug public unic, din nume + sufix aleator (greu de ghicit, nu expune ID-ul).
     */
    public static function uniqueSlug(string $name): string
    {
        $base = Str::limit(Str::slug($name), 50, '') ?: 'cv';

        do {
            $slug = $base.'-'.Str::lower(Str::random(6));
        } while (static::withTrashed()->where('slug', $slug)->exists());

        return $slug;
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return HasOne<ResumePersonal, $this>
     */
    public function personal(): HasOne
    {
        return $this->hasOne(ResumePersonal::class);
    }

    /**
     * @return HasMany<ResumeSection, $this>
     */
    public function sections(): HasMany
    {
        return $this->hasMany(ResumeSection::class)->orderBy('position')->orderBy('id');
    }

    /**
     * Vizualizările brute (pagina publică și PDF-ul public), docs/PLAN.md §9.
     *
     * @return HasMany<ResumeView, $this>
     */
    public function views(): HasMany
    {
        return $this->hasMany(ResumeView::class);
    }

    public function isOwnedBy(User $user): bool
    {
        return $this->user_id === $user->id;
    }

    public function addSection(ResumeSectionType $type, ?string $title = null, ?string $locale = null): ResumeSection
    {
        $section = new ResumeSection(['type' => $type, 'is_visible' => true]);
        $section->position = (int) $this->sections()->max('position') + 1;

        if ($title !== null && $title !== '') {
            $section->setTranslation('title', $locale ?? $this->default_locale, $title);
        }

        $this->sections()->save($section);

        return $section;
    }

    /**
     * Creează secțiunile implicite (ordinea Europass) și antetul cu datele personale.
     */
    public function initialize(): void
    {
        DB::transaction(function (): void {
            $names = preg_split('/\s+/', trim($this->user->name), 2) ?: [];

            $this->personal()->create([
                'first_name' => $names[0] ?? null,
                'last_name' => $names[1] ?? null,
                'email' => $this->user->email,
            ]);

            foreach (ResumeSectionType::defaults() as $type) {
                $this->addSection($type);
            }
        });
    }

    /**
     * Copie completă a CV-ului (date personale, secțiuni, elemente), nepublicată, cu slug nou.
     */
    public function duplicate(string $title): self
    {
        return DB::transaction(function () use ($title): self {
            $copy = $this->replicate(['slug', 'is_published', 'published_at', 'photo_path']);
            $copy->title = $title;
            $copy->visible_to_companies = false;
            $copy->slug = static::uniqueSlug($this->user->name);
            $copy->privacy = array_merge($this->privacySettings(), ['mode' => 'private']);
            $copy->save();

            if ($this->photo_path && Storage::disk('local')->exists($this->photo_path)) {
                $path = 'resume-photos/'.Str::random(40).'.jpg';
                Storage::disk('local')->copy($this->photo_path, $path);
                $copy->photo_path = $path;
                $copy->save();
            }

            if ($this->personal) {
                $copy->personal()->save($this->personal->replicate(['resume_id']));
            }

            foreach ($this->sections()->with('items')->get() as $section) {
                $newSection = $section->replicate(['resume_id']);
                $copy->sections()->save($newSection);

                foreach ($section->items as $item) {
                    $newSection->items()->save($item->replicate(['section_id']));
                }
            }

            return $copy;
        });
    }
}

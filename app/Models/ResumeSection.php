<?php

namespace App\Models;

use App\Enums\ResumeSectionType;
use Carbon\CarbonImmutable;
use Database\Factories\ResumeSectionFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Spatie\Translatable\HasTranslations;

/**
 * @property int $id
 * @property int $resume_id
 * @property ResumeSectionType $type
 * @property int $position
 * @property bool $is_visible
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property-read Resume $resume
 * @property-read Collection<int, ResumeItem> $items
 */
#[Fillable(['type', 'title', 'is_visible'])]
class ResumeSection extends Model
{
    /** @use HasFactory<ResumeSectionFactory> */
    use HasFactory, HasTranslations;

    /** @var list<string> */
    public array $translatable = ['title'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'type' => ResumeSectionType::class,
            'is_visible' => 'boolean',
            'position' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<Resume, $this>
     */
    public function resume(): BelongsTo
    {
        return $this->belongsTo(Resume::class);
    }

    /**
     * @return HasMany<ResumeItem, $this>
     */
    public function items(): HasMany
    {
        return $this->hasMany(ResumeItem::class, 'section_id')->orderBy('position')->orderBy('id');
    }

    /**
     * Titlul afișat: cel personalizat (în limba cerută) sau numele tipului de secțiune.
     */
    public function displayTitle(string $locale): string
    {
        $custom = (string) $this->getTranslation('title', $locale, false);

        if ($custom === '' && $this->type === ResumeSectionType::Custom) {
            $custom = (string) $this->getTranslation('title', $this->resume->default_locale, false);
        }

        return $custom !== '' ? $custom : $this->type->label();
    }
}

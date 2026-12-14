<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Database\Factories\ResumeItemFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Spatie\Translatable\HasTranslations;

/**
 * Element dintr-o secțiune (un loc de muncă, o școală, o limbă...).
 * Câmpurile text sunt traductibile ({ro, ru, en}); „meta” ține valorile netraductibile (link, nivel, CEFR).
 *
 * @property int $id
 * @property int $section_id
 * @property int $position
 * @property array<string, mixed>|null $meta
 * @property CarbonImmutable|null $start_date
 * @property CarbonImmutable|null $end_date
 * @property bool $is_current
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property-read ResumeSection $section
 */
#[Fillable(['title', 'subtitle', 'location', 'description', 'meta', 'start_date', 'end_date', 'is_current'])]
class ResumeItem extends Model
{
    /** @use HasFactory<ResumeItemFactory> */
    use HasFactory, HasTranslations;

    /** @var list<string> */
    public array $translatable = ['title', 'subtitle', 'location', 'description'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'meta' => 'array',
            'start_date' => 'date',
            'end_date' => 'date',
            'is_current' => 'boolean',
            'position' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<ResumeSection, $this>
     */
    public function section(): BelongsTo
    {
        return $this->belongsTo(ResumeSection::class, 'section_id');
    }

    public function text(string $field, string $locale, bool $fallback = true): string
    {
        $value = (string) $this->getTranslation($field, $locale, false);

        if ($value === '' && $fallback) {
            $value = (string) $this->getTranslation($field, $this->section->resume->default_locale, false);
        }

        return $value;
    }

    public function metaValue(string $key): mixed
    {
        return $this->meta[$key] ?? null;
    }

    /**
     * Perioada formatată „03.2021 – prezent”.
     */
    public function period(): string
    {
        if (! $this->start_date && ! $this->end_date) {
            return '';
        }

        $start = $this->start_date?->format('m.Y');
        $present = __('present');
        $end = $this->is_current ? (is_string($present) ? $present : 'present') : $this->end_date?->format('m.Y');

        return trim(($start ?? '').' – '.($end ?? ''), ' –');
    }
}

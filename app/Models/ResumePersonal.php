<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Database\Factories\ResumePersonalFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Spatie\Translatable\HasTranslations;

/**
 * Datele personale ale CV-ului (antetul). Email, telefon, adresă și data nașterii sunt criptate în DB.
 *
 * @property int $id
 * @property int $resume_id
 * @property string|null $first_name
 * @property string|null $last_name
 * @property string|null $email
 * @property string|null $phone
 * @property string|null $address
 * @property string|null $birth_date
 * @property string|null $city
 * @property string|null $country
 * @property string|null $nationality
 * @property list<array{label: string, url: string}>|null $links
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property-read Resume $resume
 */
#[Table('resume_personal')]
#[Fillable(['first_name', 'last_name', 'headline', 'email', 'phone', 'address', 'birth_date', 'city', 'country', 'nationality', 'links'])]
class ResumePersonal extends Model
{
    /** @use HasFactory<ResumePersonalFactory> */
    use HasFactory, HasTranslations;

    /** @var list<string> */
    public array $translatable = ['headline'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email' => 'encrypted',
            'phone' => 'encrypted',
            'address' => 'encrypted',
            'birth_date' => 'encrypted',
            'links' => 'array',
        ];
    }

    /**
     * @return BelongsTo<Resume, $this>
     */
    public function resume(): BelongsTo
    {
        return $this->belongsTo(Resume::class);
    }

    public function fullName(): string
    {
        return trim($this->first_name.' '.$this->last_name);
    }
}

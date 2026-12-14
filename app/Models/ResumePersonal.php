<?php

namespace App\Models;

use App\Enums\Relocation;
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
 * @property list<string>|null $work_modes
 * @property Relocation|null $relocation
 * @property list<array{label: string, url: string, network?: string}>|null $links
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property-read Resume $resume
 */
#[Table('resume_personal')]
#[Fillable(['first_name', 'last_name', 'headline', 'email', 'phone', 'address', 'birth_date', 'city', 'country', 'nationality', 'work_modes', 'relocation', 'links'])]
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
            'work_modes' => 'array',
            'relocation' => Relocation::class,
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
     * Cetățeniile, ca listă (coloana le ține separate prin virgulă).
     *
     * @return list<string>
     */
    public function nationalities(): array
    {
        return array_values(array_filter(array_map('trim', explode(',', (string) $this->nationality)), fn (string $value) => $value !== ''));
    }

    public function fullName(): string
    {
        return trim($this->first_name.' '.$this->last_name);
    }
}

<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Database\Factories\ResumeViewFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * O deschidere a CV-ului public de către un vizitator (docs/PLAN.md §9). Înregistrată de App\Stats\ViewRecorder.
 *
 * @property int $id
 * @property int $resume_id
 * @property string $kind page|pdf
 * @property CarbonImmutable $viewed_at
 * @property string $viewed_on Y-m-d (fără cast: SQLite ar salva altfel și ora, iar comparațiile pe zi n-ar mai merge)
 * @property string $locale
 * @property string|null $utm_source
 * @property string|null $utm_medium
 * @property string|null $utm_campaign
 * @property string|null $utm_content
 * @property string|null $referrer_host
 * @property int|null $send_id
 * @property string $visitor_hash
 * @property string|null $country
 * @property-read Resume $resume
 */
class ResumeView extends Model
{
    /** @use HasFactory<ResumeViewFactory> */
    use HasFactory;

    public const KIND_PAGE = 'page';

    public const KIND_PDF = 'pdf';

    public $timestamps = false;

    /**
     * Toate câmpurile sunt setate din cod (ViewRecorder), nu din formular.
     *
     * @var list<string>
     */
    protected $guarded = ['id'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'viewed_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<Resume, $this>
     */
    public function resume(): BelongsTo
    {
        return $this->belongsTo(Resume::class);
    }
}

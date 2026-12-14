<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Agregatul zilnic al vizualizărilor (per CV, zi, limbă), calculat de App\Jobs\AggregateResumeViews.
 * Rămâne și după ce rândurile brute mai vechi decât perioada de retenție sunt șterse.
 *
 * @property int $id
 * @property int $resume_id
 * @property string $day Y-m-d (fără cast, ca în ResumeView::$viewed_on)
 * @property string $locale
 * @property int $views
 * @property int $pdf_views
 * @property int $visitors
 * @property-read Resume $resume
 */
class ResumeViewDaily extends Model
{
    protected $table = 'resume_view_daily';

    public $timestamps = false;

    /** @var list<string> */
    protected $guarded = ['id'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'views' => 'integer',
            'pdf_views' => 'integer',
            'visitors' => 'integer',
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

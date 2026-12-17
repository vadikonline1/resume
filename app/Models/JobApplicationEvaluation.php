<?php

namespace App\Models;

use App\Enums\CandidateVerdict;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Evaluarea AI a unei candidaturi: verdict, motiv și verificarea fiecărui criteriu al companiei.
 *
 * @property int $id
 * @property int $job_application_id
 * @property CandidateVerdict $verdict
 * @property int $score
 * @property string $reason
 * @property array<int, array{criterion: string, status: string, note: string}>|null $checks
 * @property string $source own|platform
 * @property string $model
 * @property string|null $criteria_hash criteriile de la momentul evaluării
 * @property CarbonImmutable $evaluated_at
 * @property-read JobApplication $application
 */
#[Fillable(['job_application_id', 'verdict', 'score', 'reason', 'checks', 'source', 'model', 'criteria_hash', 'evaluated_at'])]
class JobApplicationEvaluation extends Model
{
    protected function casts(): array
    {
        return [
            'verdict' => CandidateVerdict::class,
            'score' => 'integer',
            'checks' => 'array',
            'evaluated_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<JobApplication, $this>
     */
    public function application(): BelongsTo
    {
        return $this->belongsTo(JobApplication::class, 'job_application_id');
    }
}

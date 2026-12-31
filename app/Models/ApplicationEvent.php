<?php

namespace App\Models;

use App\Enums\ApplicationStatus;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Un pas din cronologia unei aplicări: candidatura pe platformă sau trimiterea CV-ului pe email (docs/PLAN.md §8, §10).
 *
 * @property int $id
 * @property int $user_id
 * @property int|null $job_application_id
 * @property int|null $resume_send_id
 * @property string $type applied|sent|opened|response|no_response|withdrawn
 * @property ApplicationStatus|null $status
 * @property string|null $actor compania (sau domeniul destinatarului) care a făcut pasul
 * @property CarbonImmutable $occurred_at
 */
#[Fillable(['user_id', 'job_application_id', 'resume_send_id', 'type', 'status', 'actor', 'occurred_at'])]
class ApplicationEvent extends Model
{
    public const TYPE_APPLIED = 'applied';

    public const TYPE_SENT = 'sent';

    public const TYPE_OPENED = 'opened';

    public const TYPE_RESPONSE = 'response';

    public const TYPE_NO_RESPONSE = 'no_response';

    public const TYPE_WITHDRAWN = 'withdrawn';

    public $timestamps = false;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => ApplicationStatus::class,
            'occurred_at' => 'immutable_datetime',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return BelongsTo<JobApplication, $this>
     */
    public function jobApplication(): BelongsTo
    {
        return $this->belongsTo(JobApplication::class);
    }

    /**
     * @return BelongsTo<ResumeSend, $this>
     */
    public function resumeSend(): BelongsTo
    {
        return $this->belongsTo(ResumeSend::class);
    }
}

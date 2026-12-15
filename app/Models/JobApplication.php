<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Candidatura unei persoane la un anunț publicat (cu CV-ul ales și un mesaj opțional).
 *
 * @property int $id
 * @property int $job_post_id
 * @property int $user_id
 * @property int|null $resume_id
 * @property string|null $message
 * @property CarbonImmutable|null $created_at
 * @property-read JobPost $job
 * @property-read Resume|null $resume
 */
#[Fillable(['job_post_id', 'user_id', 'resume_id', 'message'])]
class JobApplication extends Model
{
    /**
     * @return BelongsTo<JobPost, $this>
     */
    public function job(): BelongsTo
    {
        return $this->belongsTo(JobPost::class, 'job_post_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return BelongsTo<Resume, $this>
     */
    public function resume(): BelongsTo
    {
        return $this->belongsTo(Resume::class);
    }
}

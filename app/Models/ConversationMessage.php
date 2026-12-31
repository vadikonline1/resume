<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Un mesaj dintr-o conversație companie–candidat.
 *
 * @property int $id
 * @property int $conversation_id
 * @property int|null $sender_id
 * @property int|null $job_application_id candidatura la care se referă mesajul
 * @property bool $from_company
 * @property string $body
 * @property CarbonImmutable|null $read_at
 * @property CarbonImmutable $created_at
 * @property-read Conversation $conversation
 * @property-read User|null $sender
 * @property-read JobApplication|null $application
 */
#[Fillable(['conversation_id', 'sender_id', 'job_application_id', 'from_company', 'body', 'read_at'])]
class ConversationMessage extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'from_company' => 'boolean',
            'read_at' => 'datetime',
            'created_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<Conversation, $this>
     */
    public function conversation(): BelongsTo
    {
        return $this->belongsTo(Conversation::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function sender(): BelongsTo
    {
        return $this->belongsTo(User::class, 'sender_id');
    }

    /**
     * @return BelongsTo<JobApplication, $this>
     */
    public function application(): BelongsTo
    {
        return $this->belongsTo(JobApplication::class, 'job_application_id');
    }
}

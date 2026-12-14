<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Prunable;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Support\Str;

/**
 * O notificare expediată (email sau alt canal), cu tot conținutul.
 *
 * @property int $id
 * @property string $channel
 * @property string|null $type
 * @property string|null $notification_id
 * @property string|null $notifiable_type
 * @property int|null $notifiable_id
 * @property string|null $from
 * @property string|null $to
 * @property string|null $cc
 * @property string|null $bcc
 * @property string|null $reply_to
 * @property string|null $subject
 * @property string|null $message_id
 * @property string|null $html_body
 * @property string|null $text_body
 * @property string|null $headers
 * @property string|null $payload
 * @property list<array{name: string, content_type: string, size: int}>|null $attachments
 * @property CarbonImmutable $sent_at
 */
class NotificationLog extends Model
{
    use Prunable;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'html_body' => 'encrypted',
            'text_body' => 'encrypted',
            'headers' => 'encrypted',
            'payload' => 'encrypted',
            'attachments' => 'array',
            'sent_at' => 'immutable_datetime',
        ];
    }

    /**
     * @return MorphTo<Model, $this>
     */
    public function notifiable(): MorphTo
    {
        return $this->morphTo();
    }

    /**
     * Numele scurt al clasei (ex. VerifyEmail, ResumeContactMessage).
     */
    public function typeName(): string
    {
        return $this->type ? class_basename($this->type) : '—';
    }

    /**
     * Intrările mai vechi decât perioada de retenție se șterg zilnic (model:prune).
     *
     * @return Builder<static>
     */
    public function prunable(): Builder
    {
        return $this->newQuery()->where('sent_at', '<', now()->subDays(max(1, (int) config('notifications.log_retention_days', 90))));
    }

    /**
     * Scurtează o listă de adrese pentru tabel.
     */
    public static function shortList(?string $value, int $limit = 60): string
    {
        return Str::limit((string) $value, $limit);
    }
}

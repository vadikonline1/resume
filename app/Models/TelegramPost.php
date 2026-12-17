<?php

namespace App\Models;

use App\Enums\TelegramPostStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphTo;

/**
 * Publicarea unui anunț (JobPost) sau CV (Resume) în Telegram: starea, topicul și mesajul trimis.
 *
 * @property int $id
 * @property string $postable_type
 * @property int $postable_id
 * @property TelegramPostStatus $status
 * @property string|null $chat_id
 * @property int|null $thread_id
 * @property int|null $message_id
 * @property int $attempts
 * @property string|null $last_error
 */
#[Fillable(['postable_type', 'postable_id', 'status', 'chat_id', 'thread_id', 'message_id', 'attempts', 'last_error', 'sent_at'])]
class TelegramPost extends Model
{
    /**
     * @return MorphTo<Model, $this>
     */
    public function postable(): MorphTo
    {
        return $this->morphTo();
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => TelegramPostStatus::class,
            'attempts' => 'integer',
            'sent_at' => 'datetime',
        ];
    }
}

<?php

namespace App\Models;

use App\Enums\PostCategory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * Maparea categorie → topic (message_thread_id) din grupul Telegram.
 * Rândul cu category NULL este topicul implicit.
 *
 * @property int $id
 * @property string|null $category
 * @property int $thread_id
 */
#[Fillable(['category', 'thread_id'])]
class TelegramTopic extends Model
{
    /**
     * Topicul în care se publică o categorie: cel mapat, altfel cel implicit (null dacă nu e setat nimic).
     */
    public static function threadFor(?PostCategory $category): ?int
    {
        $thread = $category
            ? static::query()->where('category', $category->value)->value('thread_id')
            : null;

        $thread ??= static::query()->whereNull('category')->value('thread_id');

        return $thread !== null ? (int) $thread : null;
    }
}

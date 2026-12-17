<?php

namespace App\Console\Commands;

use App\Enums\PostCategory;
use App\Enums\TelegramPostStatus;
use App\Jobs\PublishToTelegram;
use App\Models\TelegramPost;
use App\Models\TelegramTopic;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Schema;

/**
 * Maparea categoriilor pe topicurile grupului Telegram (message_thread_id) și reluarea publicărilor eșuate.
 *
 *   php artisan telegram:topics list
 *   php artisan telegram:topics set it 42        (categoria „it” → topicul cu ID-ul 42)
 *   php artisan telegram:topics set general 7    (topicul implicit, pentru categoriile nemapate)
 *   php artisan telegram:topics remove it
 *   php artisan telegram:topics retry            (republică publicările eșuate definitiv)
 *
 * ID-ul topicului apare în linkul topicului din Telegram: t.me/c/<grup>/<ID>.
 */
class TelegramTopics extends Command
{
    protected $signature = 'telegram:topics
        {action=list : list, set, remove sau retry}
        {category? : Categoria (ex. it, sales) sau „general” pentru topicul implicit}
        {thread? : ID-ul topicului (message_thread_id), pentru set}';

    protected $description = 'Administrează topicurile Telegram pe categorii și reia publicările eșuate';

    public function handle(): int
    {
        if (! Schema::hasTable('telegram_topics')) {
            $this->components->error('Rulează întâi migrările (php artisan migrate).');

            return self::FAILURE;
        }

        return match ($this->argument('action')) {
            'list' => $this->listTopics(),
            'set' => $this->setTopic(),
            'remove' => $this->removeTopic(),
            'retry' => $this->retryFailed(),
            default => $this->invalidAction(),
        };
    }

    private function listTopics(): int
    {
        $rows = TelegramTopic::query()->orderBy('category')->get()->map(fn (TelegramTopic $topic) => [
            $topic->category ?? 'general (implicit)',
            $topic->category ? (PostCategory::tryFrom($topic->category)?->label() ?? '—') : '—',
            $topic->thread_id,
        ]);

        if ($rows->isEmpty()) {
            $this->components->warn('Nu există topicuri mapate. Anunțurile și CV-urile se publică în grupul principal, fără topic.');

            return self::SUCCESS;
        }

        $this->table(['Categorie', 'Denumire', 'Topic (thread)'], $rows->all());

        return self::SUCCESS;
    }

    private function setTopic(): int
    {
        $category = $this->categoryArgument();
        $thread = $this->argument('thread');

        if ($category === false) {
            return self::FAILURE;
        }

        if (! is_numeric($thread) || (int) $thread <= 0) {
            $this->components->error('Dă ID-ul topicului (număr pozitiv), ex.: php artisan telegram:topics set it 42');

            return self::FAILURE;
        }

        TelegramTopic::query()->updateOrCreate(['category' => $category], ['thread_id' => (int) $thread]);

        $this->components->info(($category ?? 'general').' → topicul '.(int) $thread.'.');

        return self::SUCCESS;
    }

    private function removeTopic(): int
    {
        $category = $this->categoryArgument();

        if ($category === false) {
            return self::FAILURE;
        }

        $deleted = TelegramTopic::query()->where('category', $category)->delete();

        $deleted
            ? $this->components->info('Mapare ștearsă pentru '.($category ?? 'general').'.')
            : $this->components->warn('Nu există mapare pentru '.($category ?? 'general').'.');

        return self::SUCCESS;
    }

    private function retryFailed(): int
    {
        $posts = TelegramPost::query()->where('status', TelegramPostStatus::Failed->value)->get();

        foreach ($posts as $post) {
            $post->forceFill(['status' => TelegramPostStatus::Pending->value, 'last_error' => null, 'attempts' => 0])->save();
            PublishToTelegram::dispatch($post->postable_type, (int) $post->postable_id);
        }

        $this->components->info('Publicări repuse în coadă: '.$posts->count().'.');

        return self::SUCCESS;
    }

    private function invalidAction(): int
    {
        $this->components->error('Acțiune necunoscută. Folosește: list, set, remove sau retry.');

        return self::FAILURE;
    }

    /**
     * Categoria din argument: null pentru „general” (topicul implicit), șirul valid altfel false.
     */
    private function categoryArgument(): string|false|null
    {
        $category = $this->argument('category');

        if ($category === null || $category === '') {
            $this->components->error('Dă categoria (ex. it, sales) sau „general”.');

            return false;
        }

        if ($category === 'general') {
            return null;
        }

        if (! in_array($category, PostCategory::values(), true)) {
            $this->components->error('Categorie necunoscută: '.$category.'. Valori: '.implode(', ', PostCategory::values()).', general.');

            return false;
        }

        return $category;
    }
}

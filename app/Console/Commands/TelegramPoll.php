<?php

namespace App\Console\Commands;

use App\Services\TelegramBot;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;

/**
 * Răspunde la mesajele trimise botului (ex. /start) cu ID-ul Telegram al persoanei,
 * ca să-l poată copia în profil. Rulează din scheduler în fiecare minut.
 */
class TelegramPoll extends Command
{
    protected $signature = 'telegram:poll {--timeout=50 : Secunde de așteptare (long polling)}';

    protected $description = 'Răspunde la mesajele trimise botului Telegram cu ID-ul persoanei';

    private const OFFSET_KEY = 'telegram:updates-offset';

    public function handle(TelegramBot $bot): int
    {
        if (! $bot->isConfigured()) {
            $this->components->info('TELEGRAM_BOT_TOKEN / TELEGRAM_BOT_USERNAME nu sunt setate: nimic de făcut.');

            return self::SUCCESS;
        }

        $offset = (int) Cache::get(self::OFFSET_KEY, 0);
        $updates = $bot->getUpdates($offset, max(0, (int) $this->option('timeout')));
        $replied = 0;

        foreach ($updates as $update) {
            $offset = max($offset, (int) ($update['update_id'] ?? 0) + 1);
            $chatId = data_get($update, 'message.chat.id');

            if ($chatId === null || data_get($update, 'message.chat.type') !== 'private') {
                continue;
            }

            $text = __('Your Telegram ID is :id. Copy it into Settings → Profile on :app, then enable Telegram codes in Settings → Security.', [
                'id' => $chatId,
                'app' => config('app.name'),
            ]);

            if ($bot->sendMessage((string) $chatId, $text)) {
                $replied++;
            }
        }

        Cache::forever(self::OFFSET_KEY, $offset);

        $this->components->info('Mesaje noi: '.count($updates).", răspunsuri: {$replied}.");

        return self::SUCCESS;
    }
}

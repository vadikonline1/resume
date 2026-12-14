<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Trimite mesaje prin botul Telegram configurat în TELEGRAM_BOT_TOKEN / TELEGRAM_BOT_USERNAME.
 */
class TelegramBot
{
    public function isConfigured(): bool
    {
        return filled(config('services.telegram.bot_token')) && filled($this->username());
    }

    public function username(): ?string
    {
        $username = ltrim((string) config('services.telegram.bot_username'), '@');

        return $username !== '' ? $username : null;
    }

    public function url(): ?string
    {
        return $this->username() ? 'https://t.me/'.$this->username() : null;
    }

    /**
     * Mesajele noi trimise botului (long polling, fără webhook, deci merge și fără HTTPS).
     *
     * @return list<array<string, mixed>>
     */
    public function getUpdates(int $offset, int $timeout = 0): array
    {
        if (! $this->isConfigured()) {
            return [];
        }

        try {
            $response = Http::timeout($timeout + 10)->get(
                'https://api.telegram.org/bot'.config('services.telegram.bot_token').'/getUpdates',
                ['offset' => $offset, 'timeout' => $timeout, 'allowed_updates' => json_encode(['message'])],
            );

            if ($response->successful() && $response->json('ok') === true) {
                return array_values((array) $response->json('result', []));
            }

            Log::warning('Telegram getUpdates a eșuat', ['status' => $response->status(), 'description' => $response->json('description')]);
        } catch (Throwable $e) {
            Log::warning('Telegram getUpdates a eșuat', ['error' => $e->getMessage()]);
        }

        return [];
    }

    public function sendMessage(string $chatId, string $text): bool
    {
        if (! $this->isConfigured()) {
            return false;
        }

        try {
            $response = Http::timeout(10)->asJson()->post(
                'https://api.telegram.org/bot'.config('services.telegram.bot_token').'/sendMessage',
                ['chat_id' => $chatId, 'text' => $text],
            );

            if ($response->successful() && $response->json('ok') === true) {
                return true;
            }

            Log::warning('Telegram sendMessage a eșuat', ['status' => $response->status(), 'description' => $response->json('description')]);
        } catch (Throwable $e) {
            Log::warning('Telegram sendMessage a eșuat', ['error' => $e->getMessage()]);
        }

        return false;
    }
}

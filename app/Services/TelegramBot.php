<?php

namespace App\Services;

use Illuminate\Http\Client\ConnectionException;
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

    /**
     * Publicarea în grupul configurat (TELEGRAM_CHAT_ID) cere și botul și ID-ul grupului.
     */
    public function canPublish(): bool
    {
        return $this->isConfigured() && filled($this->chatId());
    }

    public function chatId(): ?string
    {
        $chatId = trim((string) config('services.telegram.chat_id'));

        return $chatId !== '' ? $chatId : null;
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

    /**
     * Trimite un mesaj într-un grup, opțional într-un topic (message_thread_id).
     * Spre deosebire de sendMessage, spune dacă eșecul merită reîncercat (rețea, 429, 5xx).
     *
     * @return array{ok: bool, message_id: ?int, description: string, retryable: bool}
     */
    public function sendToChat(string $chatId, string $text, ?int $threadId = null): array
    {
        $payload = ['chat_id' => $chatId, 'text' => $text, 'parse_mode' => 'HTML'];

        if ($threadId !== null) {
            $payload['message_thread_id'] = $threadId;
        }

        try {
            $response = Http::timeout(15)->asJson()->post(
                'https://api.telegram.org/bot'.config('services.telegram.bot_token').'/sendMessage',
                $payload,
            );
        } catch (ConnectionException $e) {
            return ['ok' => false, 'message_id' => null, 'description' => $e->getMessage(), 'retryable' => true];
        }

        if ($response->successful() && $response->json('ok') === true) {
            return [
                'ok' => true,
                'message_id' => (int) $response->json('result.message_id'),
                'description' => '',
                'retryable' => false,
            ];
        }

        $status = $response->status();

        return [
            'ok' => false,
            'message_id' => null,
            'description' => (string) $response->json('description', 'HTTP '.$status),
            'retryable' => $status === 429 || $status >= 500,
        ];
    }
}

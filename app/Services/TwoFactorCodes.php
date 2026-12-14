<?php

namespace App\Services;

use App\Enums\TwoFactorMethod;
use App\Models\User;
use App\Notifications\TwoFactorCodeNotification;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\RateLimiter;

/**
 * Coduri unice de 6 cifre trimise pe email sau Telegram (la login sau la activarea metodei).
 * În cache se păstrează doar hash-ul codului; codul expiră după 10 minute și acceptă 5 încercări.
 */
class TwoFactorCodes
{
    public const TTL_MINUTES = 10;

    public const MAX_ATTEMPTS = 5;

    public const SENDS_PER_WINDOW = 5;

    public function __construct(private TelegramBot $telegram) {}

    /**
     * @return 'sent'|'throttled'|'failed'
     */
    public function send(User $user, TwoFactorMethod $method, string $purpose): string
    {
        $limiterKey = "2fa-send:{$user->id}";

        if (RateLimiter::tooManyAttempts($limiterKey, self::SENDS_PER_WINDOW)) {
            return 'throttled';
        }

        RateLimiter::hit($limiterKey, self::TTL_MINUTES * 60);

        $code = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);

        Cache::put($this->key($user, $method, $purpose), [
            'hash' => hash('sha256', $code),
            'attempts' => 0,
        ], now()->addMinutes(self::TTL_MINUTES));

        if ($method === TwoFactorMethod::Telegram) {
            $text = __(':app: your verification code is :code. It expires in :minutes minutes.', [
                'app' => config('app.name'),
                'code' => $code,
                'minutes' => self::TTL_MINUTES,
            ]);

            return filled($user->telegram_id) && $this->telegram->sendMessage((string) $user->telegram_id, $text) ? 'sent' : 'failed';
        }

        $user->notify(new TwoFactorCodeNotification($code, self::TTL_MINUTES));

        return 'sent';
    }

    public function verify(User $user, TwoFactorMethod $method, string $purpose, string $code): bool
    {
        $key = $this->key($user, $method, $purpose);
        $entry = Cache::get($key);

        if (! is_array($entry)) {
            return false;
        }

        if (hash_equals($entry['hash'], hash('sha256', preg_replace('/\D/', '', $code) ?? ''))) {
            Cache::forget($key);

            return true;
        }

        if (++$entry['attempts'] >= self::MAX_ATTEMPTS) {
            Cache::forget($key);
        } else {
            Cache::put($key, $entry, now()->addMinutes(self::TTL_MINUTES));
        }

        return false;
    }

    private function key(User $user, TwoFactorMethod $method, string $purpose): string
    {
        return "2fa-code:{$purpose}:{$user->id}:{$method->value}";
    }
}

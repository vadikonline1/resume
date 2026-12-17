<?php

namespace App\Enums;

/**
 * Canalele prin care poate fi contactat recrutorul (email, Telegram, WhatsApp, LinkedIn etc.).
 * Valorile sunt validate la salvare; href() construiește linkul doar pentru formate sigure.
 */
enum RecruiterContactChannel: string
{
    case Email = 'email';
    case Telegram = 'telegram';
    case WhatsApp = 'whatsapp';
    case LinkedIn = 'linkedin';
    case Website = 'website';
    case Other = 'other';

    public function label(): string
    {
        return match ($this) {
            self::Email => __('Email'),
            self::Telegram => 'Telegram',
            self::WhatsApp => 'WhatsApp',
            self::LinkedIn => 'LinkedIn',
            self::Website => __('Website'),
            self::Other => __('Other platform'),
        };
    }

    /**
     * @return list<string>
     */
    public function valueRules(): array
    {
        return match ($this) {
            self::Email => ['required', 'string', 'email', 'max:190'],
            self::Telegram => ['required', 'string', 'max:190', 'regex:/^(?:https?:\/\/)?(?:www\.)?(?:t\.me\/)?@?[A-Za-z0-9_]{4,64}\/?$/i'],
            self::WhatsApp => ['required', 'string', 'max:40', 'regex:/^\+?[0-9 ()\-]{6,30}$/'],
            self::LinkedIn, self::Website => ['required', 'string', 'max:190', 'url:https'],
            self::Other => ['required', 'string', 'max:190'],
        };
    }

    /**
     * Linkul afișat pentru valoare, sau null când canalul nu are un link sigur.
     */
    public function href(string $value): ?string
    {
        $value = trim($value);

        return match ($this) {
            self::Email => filter_var($value, FILTER_VALIDATE_EMAIL) ? 'mailto:'.$value : null,
            self::Telegram => ($handle = $this->telegramHandle($value)) !== null ? 'https://t.me/'.$handle : null,
            self::WhatsApp => $this->whatsAppLink($value),
            self::LinkedIn, self::Website => filter_var($value, FILTER_VALIDATE_URL) && str_starts_with(strtolower($value), 'https://') ? $value : null,
            self::Other => null,
        };
    }

    private function telegramHandle(string $value): ?string
    {
        $handle = preg_replace('#^(?:https?://)?(?:www\.)?(?:t\.me/)?#i', '', trim($value)) ?? '';
        $handle = ltrim(rtrim($handle, '/'), '@');

        return preg_match('/^[A-Za-z0-9_]{4,64}$/', $handle) === 1 ? $handle : null;
    }

    private function whatsAppLink(string $value): ?string
    {
        $digits = preg_replace('/\D+/', '', $value) ?? '';

        return strlen($digits) >= 6 ? 'https://wa.me/'.$digits : null;
    }
}

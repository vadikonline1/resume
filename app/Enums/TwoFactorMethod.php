<?php

namespace App\Enums;

enum TwoFactorMethod: string
{
    case App = 'app';
    case Email = 'email';
    case Telegram = 'telegram';

    public function label(): string
    {
        return match ($this) {
            self::App => __('Authenticator app'),
            self::Email => __('Email'),
            self::Telegram => __('Telegram'),
        };
    }

    /**
     * Metodele care trimit un cod unic (spre deosebire de aplicația TOTP).
     */
    public function sendsCode(): bool
    {
        return $this !== self::App;
    }
}

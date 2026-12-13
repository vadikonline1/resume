<?php

namespace App\Enums;

enum Locale: string
{
    case Ro = 'ro';
    case Ru = 'ru';
    case En = 'en';

    /**
     * Numele limbii scris în limba respectivă (nu se traduce).
     */
    public function nativeName(): string
    {
        return match ($this) {
            self::Ro => 'Română',
            self::Ru => 'Русский',
            self::En => 'English',
        };
    }

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_map(fn (self $locale) => $locale->value, self::cases());
    }

    public static function default(): self
    {
        return self::tryFrom((string) config('app.default_locale')) ?? self::Ro;
    }
}

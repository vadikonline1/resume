<?php

namespace App\Enums;

/**
 * Disponibilitatea candidatului de a-și schimba locul de trai pentru un post.
 */
enum Relocation: string
{
    case No = 'no';
    case Temporary = 'temporary';
    case LongTerm = 'long_term';
    case Open = 'open';

    public function label(): string
    {
        return match ($this) {
            self::No => __('Not willing to relocate'),
            self::Temporary => __('Willing to relocate for a limited period'),
            self::LongTerm => __('Willing to relocate long-term'),
            self::Open => __('Open to discuss relocation'),
        };
    }
}

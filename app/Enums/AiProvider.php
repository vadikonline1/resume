<?php

namespace App\Enums;

/**
 * Furnizorii AI acceptați pentru cheia proprie a unui utilizator (docs/PLAN.md §13A).
 * Adresele sunt fixe: nu acceptăm URL-uri scrise de utilizator, ca serverul să nu trimită cheia altundeva (SSRF).
 */
enum AiProvider: string
{
    case Anthropic = 'anthropic';

    case OpenAi = 'openai';

    public function label(): string
    {
        return match ($this) {
            self::Anthropic => 'Anthropic (Claude)',
            self::OpenAi => 'OpenAI',
        };
    }

    public function defaultModel(): string
    {
        return match ($this) {
            self::Anthropic => 'claude-haiku-5-5',
            self::OpenAi => 'gpt-5-mini',
        };
    }

    public function defaultBaseUrl(): string
    {
        return match ($this) {
            self::Anthropic => 'https://api.anthropic.com',
            self::OpenAi => 'https://api.openai.com/v1',
        };
    }
}

<?php

namespace App\Enums;

/**
 * Nivelurile Cadrului european comun de referință pentru limbi (CEFR), folosite de Europass.
 */
enum LanguageLevel: string
{
    case A1 = 'A1';
    case A2 = 'A2';
    case B1 = 'B1';
    case B2 = 'B2';
    case C1 = 'C1';
    case C2 = 'C2';

    /**
     * Competențele evaluate separat în grila Europass.
     *
     * @return array<string, string>
     */
    public static function skills(): array
    {
        return [
            'listening' => __('Listening'),
            'reading' => __('Reading'),
            'spoken_interaction' => __('Spoken interaction'),
            'spoken_production' => __('Spoken production'),
            'writing' => __('Writing'),
        ];
    }

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_map(fn (self $level) => $level->value, self::cases());
    }
}

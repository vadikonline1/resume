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
     * Competențele evaluate separat în grila Europass, în ordinea oficială:
     * Înțelegere (ascultare, citire), Vorbire (discurs oral, conversație), Scriere.
     *
     * @return array<string, string>
     */
    public static function skills(): array
    {
        return [
            'listening' => __('Listening'),
            'reading' => __('Reading'),
            'spoken_production' => __('Spoken production'),
            'spoken_interaction' => __('Spoken interaction'),
            'writing' => __('Writing'),
        ];
    }

    /**
     * Gruparea competențelor pentru antetul grilei Europass.
     *
     * @return array<string, array{label: string, skills: list<string>}>
     */
    public static function skillGroups(): array
    {
        return [
            'understanding' => ['label' => __('Understanding'), 'skills' => ['listening', 'reading']],
            'speaking' => ['label' => __('Speaking'), 'skills' => ['spoken_production', 'spoken_interaction']],
            'writing' => ['label' => __('Writing'), 'skills' => ['writing']],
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

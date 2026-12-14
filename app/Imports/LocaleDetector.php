<?php

namespace App\Imports;

/**
 * Ghicește limba unui text de CV (ro, ru, en) după alfabet, diacritice și cuvinte frecvente.
 */
class LocaleDetector
{
    private const RO_WORDS = ['și', 'în', 'experiență', 'educație', 'limbi', 'competențe', 'prezent', 'despre', 'universitatea', 'licență', 'pentru', 'cu', 'la', 'de'];

    private const EN_WORDS = ['and', 'the', 'experience', 'education', 'skills', 'languages', 'present', 'university', 'with', 'for', 'of', 'at'];

    public static function detect(string $text): string
    {
        $sample = mb_substr($text, 0, 20000);

        $cyrillic = preg_match_all('/\p{Cyrillic}/u', $sample);
        $latin = preg_match_all('/[a-z]/i', $sample);

        if ($cyrillic > 0 && $cyrillic >= $latin * 0.6) {
            return 'ru';
        }

        $diacritics = preg_match_all('/[ăâîșşțţĂÂÎȘŞȚŢ]/u', $sample);
        $words = preg_split('/[^\p{L}]+/u', mb_strtolower($sample), -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $counts = array_count_values($words);

        $score = fn (array $list): int => array_sum(array_map(fn (string $word): int => $counts[$word] ?? 0, $list));
        $ro = $score(self::RO_WORDS) + $diacritics * 2;
        $en = $score(self::EN_WORDS);

        return $ro > $en ? 'ro' : 'en';
    }
}

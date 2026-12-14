<?php

namespace App\Imports\Parsers;

/**
 * Traduce nivelurile de limbă scrise liber (LinkedIn, CV-uri RO/RU/EN) în CEFR sau „limbă maternă”.
 */
class LanguageLevels
{
    private const NATIVE = '/native|bilingual|mother\s*tongue|first\s+language|nativ[ăa]?|matern[ăa]|limba\s+matern|родн(?:ой|ая)|носитель/iu';

    /**
     * Nivelurile LinkedIn (EN/RO/RU) → CEFR aproximativ.
     *
     * @var array<string, string>
     */
    private const DESCRIPTIVE = [
        'full professional' => 'C1',
        'professional working' => 'B2',
        'limited working' => 'B1',
        'elementary' => 'A2',
        'fluent' => 'C1',
        'advanced' => 'C1',
        'upper intermediate' => 'B2',
        'upper-intermediate' => 'B2',
        'intermediate' => 'B1',
        'pre-intermediate' => 'A2',
        'beginner' => 'A1',
        'basic' => 'A2',
        'profesional complet' => 'C1',
        'fluent ' => 'C1',
        'avansat' => 'C1',
        'mediu' => 'B1',
        'intermediar' => 'B1',
        'începător' => 'A1',
        'elementar' => 'A2',
        'свободн' => 'C1',
        'продвинут' => 'C1',
        'выше среднего' => 'B2',
        'средн' => 'B1',
        'базов' => 'A2',
        'начальн' => 'A1',
    ];

    /**
     * @return array{cefr: string, native: bool}
     */
    public static function fromText(string $text): array
    {
        if (preg_match(self::NATIVE, $text)) {
            return ['cefr' => '', 'native' => true];
        }

        if (preg_match('/\b([ABC][12])\b/u', strtoupper($text), $m)) {
            return ['cefr' => $m[1], 'native' => false];
        }

        $lower = mb_strtolower($text);
        foreach (self::DESCRIPTIVE as $needle => $level) {
            if (str_contains($lower, $needle)) {
                return ['cefr' => $level, 'native' => false];
            }
        }

        return ['cefr' => '', 'native' => false];
    }

    /**
     * Împarte „English (C1)”, „Engleză – B2”, „Русский — родной” în nume și nivel.
     *
     * @return array{title: string, cefr: string, native: bool}|null
     */
    public static function parseLine(string $line): ?array
    {
        $line = trim($line, " \t•·-–—*");
        if ($line === '' || mb_strlen($line) > 80) {
            return null;
        }

        $level = self::fromText($line);

        $name = preg_replace('/\s*[(\[].*?[)\]]\s*/u', ' ', $line) ?? $line;
        $name = preg_split('/\s*(?:[:–—|,]|\s-\s)\s*/u', $name, 2)[0] ?? $name;
        $name = preg_replace('/\b[ABC][12]\b/u', '', $name) ?? $name;
        $name = trim($name, " \t-–—:");

        if ($name === '' || mb_strlen($name) > 40 || preg_match('/\d/', $name)) {
            return null;
        }

        return ['title' => mb_convert_case($name, MB_CASE_TITLE), 'cefr' => $level['cefr'], 'native' => $level['native']];
    }
}

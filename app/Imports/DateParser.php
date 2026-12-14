<?php

namespace App\Imports;

/**
 * Citește datele și perioadele dintr-un CV, în engleză, română și rusă:
 * „Jan 2020”, „ianuarie 2020”, „янв. 2020”, „03.2021”, „2021-03”, „2020”, „Present”, „prezent”, „настоящее время”.
 * Rezultatul este „YYYY-MM” (luna 01 când lipsește).
 */
class DateParser
{
    /** @var array<string, int> */
    private const MONTHS = [
        // English
        'january' => 1, 'jan' => 1, 'february' => 2, 'feb' => 2, 'march' => 3, 'mar' => 3, 'april' => 4, 'apr' => 4,
        'may' => 5, 'june' => 6, 'jun' => 6, 'july' => 7, 'jul' => 7, 'august' => 8, 'aug' => 8,
        'september' => 9, 'sept' => 9, 'sep' => 9, 'october' => 10, 'oct' => 10, 'november' => 11, 'nov' => 11,
        'december' => 12, 'dec' => 12,
        // Română
        'ianuarie' => 1, 'ian' => 1, 'februarie' => 2, 'martie' => 3, 'aprilie' => 4, 'mai' => 5, 'iunie' => 6, 'iun' => 6,
        'iulie' => 7, 'iul' => 7, 'septembrie' => 9, 'octombrie' => 10, 'noiembrie' => 11, 'noi' => 11, 'decembrie' => 12,
        // Русский (именительный и родительный падеж)
        'январь' => 1, 'января' => 1, 'янв' => 1, 'февраль' => 2, 'февраля' => 2, 'фев' => 2, 'февр' => 2,
        'март' => 3, 'марта' => 3, 'мар' => 3, 'апрель' => 4, 'апреля' => 4, 'апр' => 4, 'май' => 5, 'мая' => 5,
        'июнь' => 6, 'июня' => 6, 'июн' => 6, 'июль' => 7, 'июля' => 7, 'июл' => 7, 'август' => 8, 'августа' => 8, 'авг' => 8,
        'сентябрь' => 9, 'сентября' => 9, 'сен' => 9, 'сент' => 9, 'октябрь' => 10, 'октября' => 10, 'окт' => 10,
        'ноябрь' => 11, 'ноября' => 11, 'ноя' => 11, 'нояб' => 11, 'декабрь' => 12, 'декабря' => 12, 'дек' => 12,
    ];

    private const PRESENT = 'present|current|now|today|prezent|până\s+în\s+prezent|în\s+prezent|actual|по\s+настоящее\s+время|настоящее\s+время|наст\.\s*время|н\.\s*в\.|сейчас|по\s+н\.\s*в\.';

    public static function presentPattern(): string
    {
        return self::PRESENT;
    }

    /**
     * Expresia regulată (fără delimitatori) pentru o dată singulară.
     */
    public static function datePattern(): string
    {
        $names = array_keys(self::MONTHS);
        usort($names, fn (string $a, string $b): int => mb_strlen($b) <=> mb_strlen($a));
        $months = implode('|', array_map(fn (string $name): string => preg_quote($name, '/'), $names));

        return '(?:(?:'.$months.')\.?\s+\d{4}|\d{1,2}[.\/]\d{4}|\d{4}-\d{1,2}(?:-\d{1,2})?|\d{1,2}\.\d{1,2}\.\d{4}|(?:19|20)\d{2})';
    }

    /**
     * Caută o perioadă „început – sfârșit” într-un rând.
     *
     * @return array{start: string, end: string, current: bool, match: string}|null
     */
    public static function findRange(string $line): ?array
    {
        $date = self::datePattern();
        $pattern = '/(?<start>'.$date.')\s*(?:-|–|—|―|to|până\s+la|până\s+în|по|until)\s*(?<end>'.$date.'|'.self::PRESENT.')/iu';

        if (preg_match($pattern, $line, $m)) {
            $start = self::parse($m['start']);
            $current = self::isPresent($m['end']);
            $end = $current ? null : self::parse($m['end']);

            if ($start !== null) {
                return ['start' => $start, 'end' => $end ?? '', 'current' => $current, 'match' => $m[0]];
            }
        }

        // „din 2020” / „since 2020” / „с 2020”
        if (preg_match('/(?:since|din|с|from)\s+(?<start>'.$date.')/iu', $line, $m) && ($start = self::parse($m['start']))) {
            return ['start' => $start, 'end' => '', 'current' => true, 'match' => $m[0]];
        }

        return null;
    }

    public static function isPresent(string $value): bool
    {
        return (bool) preg_match('/^\s*(?:'.self::PRESENT.')\s*$/iu', $value);
    }

    /**
     * O singură dată în formatul „YYYY-MM”, sau null.
     */
    public static function parse(?string $value): ?string
    {
        $value = mb_strtolower(trim((string) $value));
        $value = trim($value, " \t\n\r\0\x0B.,()");

        if ($value === '' || self::isPresent($value)) {
            return null;
        }

        // 2021-03 sau 2021-03-15
        if (preg_match('/^(\d{4})-(\d{1,2})(?:-\d{1,2})?$/', $value, $m)) {
            return self::format((int) $m[1], (int) $m[2]);
        }

        // 15.03.2021
        if (preg_match('/^\d{1,2}\.(\d{1,2})\.(\d{4})$/', $value, $m)) {
            return self::format((int) $m[2], (int) $m[1]);
        }

        // 03.2021, 03/2021
        if (preg_match('/^(\d{1,2})[.\/](\d{4})$/', $value, $m)) {
            return self::format((int) $m[2], (int) $m[1]);
        }

        // 2021
        if (preg_match('/^(\d{4})$/', $value, $m)) {
            return self::format((int) $m[1], 1);
        }

        // Jan 2021, ianuarie 2021, янв. 2021
        if (preg_match('/^(\p{L}+)\.?\s+(\d{4})$/u', $value, $m) && isset(self::MONTHS[$m[1]])) {
            return self::format((int) $m[2], self::MONTHS[$m[1]]);
        }

        // 1/2/2015 (formatul american din exporturile LinkedIn: luna/ziua/anul)
        if (preg_match('/^(\d{1,2})\/\d{1,2}\/(\d{4})$/', $value, $m)) {
            return self::format((int) $m[2], (int) $m[1]);
        }

        return null;
    }

    /**
     * Normalizează o valoare „YYYY-MM” deja structurată (din formular sau de la AI).
     */
    public static function normalize(mixed $value): string
    {
        if (! is_string($value) && ! is_int($value)) {
            return '';
        }

        return self::parse((string) $value) ?? '';
    }

    private static function format(int $year, int $month): ?string
    {
        if ($year < 1940 || $year > (int) date('Y') + 10 || $month < 1 || $month > 12) {
            return null;
        }

        return sprintf('%04d-%02d', $year, $month);
    }
}

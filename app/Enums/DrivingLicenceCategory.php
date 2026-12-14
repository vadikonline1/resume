<?php

namespace App\Enums;

/**
 * Categoriile permisului de conducere (UE, preluate și de Republica Moldova).
 */
enum DrivingLicenceCategory: string
{
    case AM = 'AM';
    case A1 = 'A1';
    case A2 = 'A2';
    case A = 'A';
    case B1 = 'B1';
    case B = 'B';
    case BE = 'BE';
    case C1 = 'C1';
    case C1E = 'C1E';
    case C = 'C';
    case CE = 'CE';
    case D1 = 'D1';
    case D1E = 'D1E';
    case D = 'D';
    case DE = 'DE';
    case Tr = 'Tr';

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_map(fn (self $category) => $category->value, self::cases());
    }

    /**
     * Categoriile găsite într-un text liber („B, C1E”, „cat. B și C”), în ordinea standard.
     *
     * @return list<string>
     */
    public static function parse(string $text): array
    {
        preg_match_all('/(?<![\p{L}\d])(AM|A1|A2|A|B1|BE|B|C1E|C1|CE|C|D1E|D1|DE|D|Tr)(?![\p{L}\d])/u', $text, $matches);

        return self::sort($matches[1]);
    }

    /**
     * @param  array<int, mixed>  $values
     * @return list<string>
     */
    public static function sort(array $values): array
    {
        return array_values(array_intersect(self::values(), $values));
    }
}
